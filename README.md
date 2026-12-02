<img src=".wordpress-org/icon-256x256.png" width="96" height="96" alt="">

# Freeday Vietnam Address

Vietnam's official 34 provinces and cities and 3,321 wards, communes and special zones for WordPress and WooCommerce — a searchable ward picker, server-side validation and a read-only REST API, with no external requests.

Since 1 July 2025 Vietnam has a two-level administrative system: province → ward / commune, with no district level. This plugin follows that structure and ships the official list.

- **WordPress.org:** https://wordpress.org/plugins/freeday-vietnam-address/
- **Download:** [latest release](https://github.com/opens-freeday/freeday-vietnam-address/releases/latest) (`freeday-vietnam-address-<version>.zip`)
- **Documentation:** https://opens.freedayos.com/docs/freeday-vietnam-address/
- **Product page and live demo:** https://opens.freedayos.com/freeday-vietnam-address/

## Features

- **Province field** for Vietnam (WooCommerce "state") with stable keys (`HCM`, `HN`…) that never change, so shipping zones keep working.
- **Ward / commune picker**: the "city" field opens a searchable list of the chosen province. Typing without accents works (`ben thanh` → Phường Bến Thành). Block checkout, cart, classic checkout and My Account.
- **Server-side check**: a Vietnamese address must use a ward of its province; close spellings are corrected to the official name. The official 5-digit code is saved on the order and the customer.
- **Any form**: the same picker works on forms of other plugins and themes.
- **Read-only REST API**: provinces, wards with search, lookup and ward by code.
- **No external requests**: the data ships with the plugin. English interface with a bundled Vietnamese translation.

## Requirements

- WordPress 6.5 or newer
- PHP 7.4 or newer
- WooCommerce 8 or newer — optional

## Installation

1. In WordPress, go to **Plugins → Add New Plugin**, search for **Freeday Vietnam Address** and click **Install Now** — or run `wp plugin install freeday-vietnam-address --activate`.
2. Without access to the directory: download `freeday-vietnam-address-<version>.zip` from the [latest release](https://github.com/opens-freeday/freeday-vietnam-address/releases/latest) and upload it in **Plugins → Add New Plugin → Upload Plugin**.
3. Activate it. With WooCommerce, Vietnamese addresses use the new fields right away. Optional settings are in **Settings → Vietnam Address**.

Use the release zip, not GitHub's "Download ZIP" button: the repository keeps the plugin in the `plugin/` folder next to the build tools.

## For developers

Everything below is a stable public API (`VAFW_API_VERSION`, currently 1). Full reference: https://opens.freedayos.com/docs/freeday-vietnam-address/

- **PHP:** `vafw_provinces()`, `vafw_get_province( $key_or_code )`, `vafw_wards( $province )`, `vafw_get_ward( $code )`, `vafw_find_ward( $province, $text )`, `vafw_enqueue_picker()`
- **REST** (`/wp-json/freeday-vietnam-address/v1`): `GET /provinces`, `/provinces/{key|code}/wards?search=`, `/lookup?province=&ward=`, `/wards/{code}`, `/meta`
- **Picker on any form:** `<input data-vafw-ward data-vafw-province="#province" data-vafw-code="#ward-code">`, or `window.vafw.attach( input, { province, country, code } )`
- **Hooks:** action `vafw_loaded`; filters `vafw_settings`, `vafw_woocommerce_enabled`, `vafw_find_ward`, `vafw_address_format`, `vafw_load_picker`, `vafw_rest_enabled`, `vafw_data_dir`, `vafw_data_url`
- **Meta on orders and customers:** `_vafw_billing_ward`, `_vafw_shipping_ward` (5-digit official code)

```php
$ward = vafw_find_ward( 'HCM', 'ben thanh' );
// [ 'code' => '26743', 'name' => 'Phường Bến Thành' ]
```

## Data source and licence

The list comes only from the [Registry of administrative units](https://danhmuchanhchinh.nso.gov.vn/) of the General Statistics Office of Vietnam (Cục Thống kê, Bộ Tài chính). Codes follow Decision 19/2025/QĐ-TTg and later resolutions. Version 1.0.0 is valid as of 29 November 2026.

Names and codes of administrative units are set by legal documents of the State; under Article 15 of Vietnam's Law on Intellectual Property they are not protected by copyright. The plugin only converts the official list to JSON — it never changes a name or a code — and those files are distributed under the same licence as the plugin.

`tools/fetch-data.mjs` rebuilds `plugin/data/` from the registry's public web service, so anyone can check the data.

## Building from source

Node.js 20.15 or newer; no `npm install` needed.

| Command | What it does |
|---|---|
| `npm run data` | Fetches the registry as of today into `plugin/data/` (`node tools/fetch-data.mjs 31/12/2026` for another date). Stops if counts, codes or provinces look wrong. |
| `npm run i18n` | Builds `plugin/languages/` (`.pot` and the Vietnamese `.l10n.php`) from `i18n/vi.json`. |
| `npm run package` | Checks versions and translations, then writes `dist/freeday-vietnam-address-<version>.zip`. |

```
plugin/                      the plugin ("freeday-vietnam-address" once installed)
  freeday-vietnam-address.php
  includes/                  data, settings, WooCommerce, REST API, admin page
  assets/                    picker and admin scripts and styles (plain JavaScript, no build step)
  data/                      provinces.json, wards/<province code>.json, meta.json
  languages/                 generated from i18n/
  readme.txt                 WordPress.org readme
i18n/vi.json                 Vietnamese translation
tools/                       data, translation and packaging scripts
```

## Support and contributing

- Bugs and questions: [GitHub issues](https://github.com/opens-freeday/freeday-vietnam-address/issues)
- Email: opens@freedayos.com
- Pull requests are welcome. Please keep the public API unchanged and the code within the WordPress coding standards.

## License

GPLv2 or later. See [LICENSE](LICENSE).

Made by [Freeday Technology Teams](https://opens.freedayos.com/).
