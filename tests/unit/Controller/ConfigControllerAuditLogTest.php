<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Giphy\Tests\Controller;

use OCA\Giphy\AppInfo\Application;
use OCA\Giphy\AuditLog\AuditLogger;
use OCA\Giphy\AuditLog\Operation;
use OCA\Giphy\Controller\ConfigController;
use OCP\AppFramework\Services\IAppConfig;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IRequest;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;

/**
 * Drives ConfigController with the requests the settings pages send and checks
 * every entry it writes to the audit log.
 */
class ConfigControllerAuditLogTest extends TestCase {
	private const API_KEY = 'the-giphy-api-key';

	/** @var array<string, array{string, bool}> value and whether it is stored lazily */
	private array $appValues = [];
	/** @var list<array{Operation, string, array<string, mixed>, string, array<string, array{string, bool}>}> operation, message, parameters, the message as admin_audit writes it, the app values at that moment */
	private array $entries = [];

	private function createController(): ConfigController {
		$appConfig = $this->createMock(IAppConfig::class);
		// like on the server before lazy values are loaded, a read without lazy: true gets the default for a value stored lazily (a lazy read sees both)
		$appConfig->method('getAppValueString')->willReturnCallback(function ($k, $d = '', $lazy = false): string {
			[$value, $storedLazy] = $this->appValues[$k] ?? [$d, $lazy];
			return !$storedLazy || $lazy ? $value : $d;
		});
		$appConfig->method('setAppValueString')->willReturnCallback(function ($k, $v, $lazy = false, $sensitive = false): bool {
			$this->appValues[$k] = [$v, $lazy];
			return true;
		});

		// ICrypto::encrypt() uses a random IV, so the same value never encrypts to the same string twice
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(fn (string $v) => 'enc:' . bin2hex(random_bytes(4)) . ':' . base64_encode($v));
		$crypto->method('decrypt')->willReturnCallback(function (string $v): string {
			if (!str_starts_with($v, 'enc:')) {
				throw new \Exception('HMAC does not match.');
			}
			return base64_decode(explode(':', $v, 3)[2]);
		});

		$auditLogger = $this->createMock(AuditLogger::class);
		$auditLogger->method('log')->willReturnCallback(function (Operation $operation, string $message, array $parameters = []): void {
			// the real AuditLogger formats the message, and admin_audit runs vsprintf() on it with the parameters
			$events = [];
			$dispatcher = $this->createMock(IEventDispatcher::class);
			$dispatcher->method('dispatchTyped')->willReturnCallback(function (Event $event) use (&$events): void {
				$events[] = $event;
			});
			(new AuditLogger($dispatcher))->log($operation, $message, $parameters);
			$written = vsprintf($events[0]->getLogMessage(), array_values($events[0]->getParameters()));
			$this->entries[] = [$operation, $message, $parameters, $written, $this->appValues];
		});

		return new ConfigController(
			Application::APP_ID,
			$this->createMock(IRequest::class),
			$appConfig,
			$this->createMock(IConfig::class),
			$crypto,
			$auditLogger,
			'admin',
		);
	}

	/** @return list<array{Operation, array<string, mixed>}> */
	private function operationsAndParameters(): array {
		return array_map(static fn (array $entry) => [$entry[0], $entry[2]], $this->entries);
	}

	private function storeApiKey(string $value): void {
		$this->appValues['api_key'] = ['enc:0:' . base64_encode($value), false];
	}

	public function testSwitchWritesOneEntryWithItsValue(): void {
		// AdminSettings.vue onCheckboxChanged()
		$this->createController()->setAdminConfig(['link_preview_enabled' => '0']);

		$this->assertSame([[Operation::AdminConfigUpdated, ['config_key' => 'link_preview_enabled', 'config_value' => '0']]], $this->operationsAndParameters());
		$this->assertSame('Giphy admin setting link_preview_enabled was changed to 0', $this->entries[0][3]);
		// written after the value is stored
		$this->assertSame(['0', false], $this->entries[0][4]['link_preview_enabled'] ?? null);
	}

	public function testSwitchesWriteAnEntryOnlyWhenTheyChange(): void {
		// both switches are on until an admin turns them off
		$this->createController()->setAdminConfig(['search_gifs_enabled' => '1']);
		$this->createController()->setAdminConfig(['search_gifs_enabled' => '0']);
		$this->createController()->setAdminConfig(['search_gifs_enabled' => '0']);
		$this->createController()->setAdminConfig(['search_gifs_enabled' => '1']);

		$this->assertSame([
			[Operation::AdminConfigUpdated, ['config_key' => 'search_gifs_enabled', 'config_value' => '0']],
			[Operation::AdminConfigUpdated, ['config_key' => 'search_gifs_enabled', 'config_value' => '1']],
		], $this->operationsAndParameters());
	}

	public function testRatingWritesOneEntryWithItsValue(): void {
		// AdminSettings.vue onRatingChange()
		$this->createController()->setAdminConfig(['rating' => 'pg-13']);

		$this->assertSame([[Operation::AdminConfigUpdated, ['config_key' => 'rating', 'config_value' => 'pg-13']]], $this->operationsAndParameters());
		$this->assertSame('Giphy admin setting rating was changed to pg-13', $this->entries[0][3]);
		// written after the value is stored
		$this->assertSame(['pg-13', true], $this->entries[0][4]['rating'] ?? null);
	}

	public function testTheRatingTheAppAlreadyUsesWritesNoEntry(): void {
		// the default rating, never stored, then stored empty, which the app also reads as the default
		$this->createController()->setAdminConfig(['rating' => Application::DEFAULT_RATING]);
		$this->appValues['rating'] = ['', true];
		$this->createController()->setAdminConfig(['rating' => Application::DEFAULT_RATING]);
		$this->appValues['rating'] = ['r', true];
		$this->createController()->setAdminConfig(['rating' => 'r']);

		$this->assertSame([], $this->entries);
	}

	public function testApiKeyWritesOneEntryWithoutTheKey(): void {
		// AdminSettings.vue onInput()
		$this->createController()->setSensitiveAdminConfig(['api_key' => self::API_KEY]);

		$this->assertSame([[Operation::AdminConfigUpdated, ['config_key' => 'api_key']]], $this->operationsAndParameters());
		$this->assertSame('Giphy admin setting api_key was changed', $this->entries[0][3]);
		// written after the new key is stored
		$this->assertStringEndsWith(':' . base64_encode(self::API_KEY), $this->entries[0][4]['api_key'][0] ?? '');
	}

	public function testTheSameApiKeyTypedAgainWritesNoEntry(): void {
		$this->storeApiKey(self::API_KEY);

		$this->createController()->setSensitiveAdminConfig(['api_key' => self::API_KEY]);

		$this->assertSame([], $this->entries);
	}

	public function testClearingTheApiKeyWritesOneEntry(): void {
		$this->storeApiKey(self::API_KEY);

		// the field's clear button
		$this->createController()->setSensitiveAdminConfig(['api_key' => '']);

		$this->assertSame([[Operation::AdminConfigUpdated, ['config_key' => 'api_key']]], $this->operationsAndParameters());
		$this->assertSame('', $this->appValues['api_key'][0]);
	}

	public function testAnApiKeyThatCannotBeDecryptedCountsAsEmpty(): void {
		$this->appValues['api_key'] = ['not-a-ciphertext', false];

		$this->createController()->setSensitiveAdminConfig(['api_key' => '']);
		$this->appValues['api_key'] = ['not-a-ciphertext', false];
		$this->createController()->setSensitiveAdminConfig(['api_key' => self::API_KEY]);

		$this->assertSame([[Operation::AdminConfigUpdated, ['config_key' => 'api_key']]], $this->operationsAndParameters());
		$this->assertStringStartsWith('enc:', $this->appValues['api_key'][0]);
	}

	public function testRejectedRequestWritesNoEntry(): void {
		$this->createController()->setAdminConfig(['link_preview_enabled' => '0', 'enabled' => 'no']);
		$this->createController()->setSensitiveAdminConfig(['api_key' => ['not', 'a', 'string']]);

		$this->assertSame([], $this->entries);
	}

	public function testUserPreferencesWriteNoEntry(): void {
		// PersonalSettings.vue onCheckboxChanged()
		$this->createController()->setUserConfig(['link_preview_enabled' => '0']);

		$this->assertSame([], $this->entries);
	}

	public function testNoApiKeyReachesTheAuditLog(): void {
		$this->createController()->setSensitiveAdminConfig(['api_key' => self::API_KEY]);
		$this->createController()->setSensitiveAdminConfig(['api_key' => 'another-api-key']);

		$this->assertCount(2, $this->entries);
		$written = json_encode(array_map(static fn (array $e) => [$e[2], $e[3]], $this->entries), JSON_UNESCAPED_SLASHES);
		foreach ([self::API_KEY, 'another-api-key'] as $secret) {
			$this->assertStringNotContainsString($secret, $written);
		}
	}
}
