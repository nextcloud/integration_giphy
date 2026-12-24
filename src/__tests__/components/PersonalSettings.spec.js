/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const axiosMock = vi.hoisted(() => ({
	put: vi.fn(),
}))
vi.mock('@nextcloud/axios', () => ({ default: axiosMock }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => path,
}))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({
		admin_search_gifs_enabled: true,
		admin_link_preview_enabled: true,
		search_gifs_enabled: true,
		link_preview_enabled: false,
	}),
}))
vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: vi.fn(),
	showError: vi.fn(),
}))

import { showError, showSuccess } from '@nextcloud/dialogs'
import PersonalSettings from '../../components/PersonalSettings.vue'

describe('PersonalSettings', () => {
	beforeEach(() => {
		vi.resetAllMocks()
		axiosMock.put.mockResolvedValue({})
	})

	it('saves a switch', async () => {
		const wrapper = mount(PersonalSettings, { shallow: true })

		wrapper.vm.onCheckboxChanged(true, 'link_preview_enabled')
		await flushPromises()

		expect(axiosMock.put).toHaveBeenCalledWith('/apps/integration_giphy/config', { values: { link_preview_enabled: '1' } })
		expect(showSuccess).toHaveBeenCalledWith('Giphy options saved')
		expect(showError).not.toHaveBeenCalled()
	})

	it.each([
		['what the server said', { response: { data: { error: 'disk full' } } }, 'Failed to save Giphy options: disk full'],
		['only the failure when the server gives no reason', { response: { data: {} } }, 'Failed to save Giphy options: '],
		['only the failure without a connection', new Error('Network Error'), 'Failed to save Giphy options: '],
	])('reports %s when saving fails', async (_, error, message) => {
		axiosMock.put.mockRejectedValue(error)
		const wrapper = mount(PersonalSettings, { shallow: true })

		wrapper.vm.onCheckboxChanged(true, 'link_preview_enabled')
		await flushPromises()

		expect(showError).toHaveBeenCalledWith(message)
		expect(showSuccess).not.toHaveBeenCalled()
	})
})
