# OxPay Crypto Payment Gateway for Paymenter v1

Accept global cryptocurrency payments — **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, ERC-20), USDC, TON, SOL, BTC**, and more — natively in **Paymenter v1** via **OxPay by OxWallet / OxLabs**.

- **Website:** https://oxwallet.app/oxpay
- **Repository:** https://github.com/Oxchanger/oxpay-paymenter
- **License:** MIT

## Features

- Native Paymenter v1 Laravel Gateway Extension (`Paymenter\Extensions\Gateways\OxPay\OxPay`)
- Uses Laravel `Http` facade for `POST /v1/pay/invoices` and `GET /v1/pay/invoices/{invoiceCode}`
- Supports Non-Custodial (Direct to Merchant Wallet) and Custodial (OxPay Merchant Vault) settlement modes
- Strict HMAC-SHA256 webhook verification (`X-OxPay-Timestamp` + `.` + raw body, compared with `hash_equals`)
- Idempotent invoice settlement via `ExtensionHelper::addPayment` with duplicate transaction protection
- Handles `webhook.test`, `PAID`, `OVERPAID`, `PARTIALLY_PAID`, `EXPIRED`, and `FAILED` statuses

## Requirements

- Paymenter v1.x (Laravel 11 / PHP 8.2+)
- An OxPay merchant account at [oxwallet.app/oxpay](https://oxwallet.app/oxpay)

## Installation

1. Create the directory `extensions/Gateways/OxPay/` inside your Paymenter installation.
2. Copy `OxPay.php` into `extensions/Gateways/OxPay/OxPay.php`.
3. In your Paymenter Admin Panel, navigate to **Extensions -> Gateways** and enable **OxPay**.
4. Configure:
   - **OxPay API Base URL:** `https://oxwallet.app`
   - **OxPay API Key:** Your `oxp_live_...` or `oxp_test_...` API key
   - **Webhook Secret:** Your OxPay HMAC-SHA256 webhook secret
   - **Custody Mode:** Store Default, Non-Custodial, or Custodial
5. In your OxPay Merchant Dashboard, set the Webhook URL to:
   ```
   https://your-paymenter-domain.com/extensions/oxpay/webhook
   ```
6. Send a test webhook from OxPay to confirm `{"ok": true, "message": "OxPay Paymenter webhook verified"}`.

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Founding 50 Offer (0% up to $10K, then 0.5% flat):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_paymenter)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_paymenter)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_paymenter)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_paymenter)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

Released under the [MIT License](LICENSE). Copyright (c) 2026 OxWallet / OxLabs.
