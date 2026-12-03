<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: CC0-1.0
-->
# Giphy integration in Nextcloud

This app adds:
* A search provider for GIFs
* A link reference provider to render links to GIFs in Talk and Text
* A custom link picker to get GIF links

> **Note:** To use Smart Picker, start typing with `/giphy`.

## 🔧 Configuration

### Admin settings

There is a "Connected accounts" **admin** settings section to set your Giphy API key.
You can create a Giphy API key at https://developers.giphy.com/dashboard

> **Note:** When creating a Giphy API, select the "SDK" type.

### Audit log

When the **admin_audit** app is enabled, the app writes these actions to the audit log. On Nextcloud 36 and later, the operation is in the `data.operation` field of the entry.

| Operation | Written when |
|---|---|
| `integration_giphy.admin_config.updated` | An admin changed a setting in the "Connected accounts" admin section. The value is written for the rating filter and the switches. For the API key, only the name of the setting is written. |

The API key is never written to the audit log.

## 🛠️ State of maintenance

While there are some things that could be done to further improve this app, the app is currently maintained with **limited effort**. This means:

* The main functionality works for the majority of the use cases
* We will ensure that the app will continue to work like this for future releases and we will fix bugs that we classify as 'critical'
* We will not invest further development resources ourselves in advancing the app with new features
* We do review and enthusiastically welcome community PR's

We would be more than excited if you would like to collaborate with us. We will merge pull requests for new features and fixes. We also would love to welcome co-maintainers.

If you are a customer of Nextcloud and you have a strong business case for any development of this app, we will consider your wishes for our roadmap. Please contact your account manager to talk about the possibilities.
