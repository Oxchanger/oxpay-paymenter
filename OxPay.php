<?php
/**
 * OxPay Crypto Payment Gateway Extension for Paymenter v1
 *
 * Accept USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, ERC-20), USDC, TON, SOL,
 * BTC, and more in Paymenter v1 via OxPay (Non-Custodial Direct Wallet or Custodial Vault).
 *
 * @package   OxPay\Paymenter
 * @author    OxWallet / OxLabs <https://oxwallet.app/oxpay>
 * @license   MIT
 * @version   1.0.0
 * @link      https://github.com/Oxchanger/oxpay-paymenter
 */

namespace Paymenter\Extensions\Gateways\OxPay;

use App\Classes\Extension\Gateway;
use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;

class OxPay extends Gateway
{
    public const PLUGIN_VERSION = '1.0.0';

    /**
     * Register the OxPay webhook route when the extension boots.
     */
    public function boot(): void
    {
        if (!Route::has('extensions.gateways.oxpay.webhook')) {
            Route::post('/extensions/oxpay/webhook', [self::class, 'webhook'])
                ->name('extensions.gateways.oxpay.webhook');
        }
    }

    /**
     * Define admin configuration fields for Paymenter v1.
     *
     * @param array<string, mixed> $values
     * @return array<int, array<string, mixed>>
     */
    public function getConfig($values = []): array
    {
        return [
            [
                'name'        => 'api_url',
                'label'       => 'OxPay API Base URL',
                'type'        => 'text',
                'default'     => 'https://oxwallet.app',
                'description' => 'OxPay API endpoint base URL. Default: https://oxwallet.app',
                'required'    => true,
            ],
            [
                'name'        => 'api_key',
                'label'       => 'OxPay API Key (X-OxPay-Key)',
                'type'        => 'password',
                'description' => 'Your Live (oxp_live_...) or Sandbox (oxp_test_...) API key from OxWallet -> OxPay.',
                'required'    => true,
            ],
            [
                'name'        => 'webhook_secret',
                'label'       => 'Webhook Secret (HMAC-SHA256)',
                'type'        => 'password',
                'description' => 'HMAC-SHA256 secret used to verify X-OxPay-Signature headers. Set Webhook URL to /extensions/oxpay/webhook.',
                'required'    => true,
            ],
            [
                'name'        => 'custody_mode',
                'label'       => 'Custody Mode',
                'type'        => 'select',
                'default'     => '',
                'options'     => [
                    ''              => 'Use Store Default',
                    'non_custodial' => 'Non-Custodial (Direct to Merchant Wallet)',
                    'custodial'     => 'Custodial (OxPay Merchant Vault)',
                ],
                'description' => 'Choose direct non-custodial wallet settlement or OxPay merchant vault settlement.',
                'required'    => false,
            ],
        ];
    }

    /**
     * Create an OxPay invoice and return the hosted checkout redirect URL.
     *
     * @param Invoice   $invoice
     * @param float|int $total
     * @return string
     */
    public function pay(Invoice $invoice, $total): string
    {
        $apiUrl      = $this->getApiUrl();
        $apiKey      = trim((string) $this->config('api_key'));
        $custodyMode = trim((string) $this->config('custody_mode'));

        if ($apiKey === '') {
            throw new RuntimeException('OxPay API Key is not configured.');
        }

        if (!in_array($custodyMode, ['', 'non_custodial', 'custodial'], true)) {
            $custodyMode = '';
        }

        $user          = $invoice->user;
        $customerEmail = $user ? (string) ($user->email ?? '') : '';
        $customerName  = $user
            ? trim((string) ($user->name ?? (($user->first_name ?? '') . ' ' . ($user->last_name ?? ''))))
            : '';

        $invoiceUrl = route('invoices.show', $invoice);
        $webhookUrl = Route::has('extensions.gateways.oxpay.webhook')
            ? route('extensions.gateways.oxpay.webhook')
            : url('/extensions/oxpay/webhook');

        $payload = [
            'amount'      => number_format((float) $total, 2, '.', ''),
            'currency'    => strtoupper((string) $invoice->currency_code),
            'orderId'     => (string) $invoice->id,
            'title'       => config('app.name', 'Paymenter') . ' Invoice #' . $invoice->id,
            'custodyMode' => $custodyMode,
            'returnUrl'   => $invoiceUrl,
            'cancelUrl'   => $invoiceUrl,
            'webhookUrl'  => $webhookUrl,
            'customer'    => [
                'email' => $customerEmail,
                'name'  => $customerName,
            ],
            'metadata'    => [
                'platform'      => 'paymenter',
                'pluginVersion' => self::PLUGIN_VERSION,
            ],
        ];

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
            'X-OxPay-Key'  => $apiKey,
        ])->timeout(20)->post($apiUrl . '/v1/pay/invoices', $payload);

        $data = $response->json();
        if (!$response->successful() || empty($data['ok']) || empty($data['invoice']['checkoutUrl'])) {
            $error = is_array($data) && !empty($data['error'])
                ? (string) $data['error']
                : ('OxPay API returned HTTP ' . $response->status());
            Log::error('OxPay Paymenter invoice creation failed', [
                'invoice_id' => $invoice->id,
                'status'     => $response->status(),
                'error'      => $error,
            ]);
            throw new RuntimeException('OxPay error: ' . $error);
        }

        return (string) $data['invoice']['checkoutUrl'];
    }

    /**
     * Fetch an existing OxPay invoice by invoiceCode.
     *
     * @param string $invoiceCode
     * @return array<string, mixed>|null
     */
    public function getInvoice(string $invoiceCode): ?array
    {
        $apiKey = trim((string) $this->config('api_key'));
        if ($apiKey === '') {
            return null;
        }

        $response = Http::withHeaders([
            'Accept'      => 'application/json',
            'X-OxPay-Key' => $apiKey,
        ])->timeout(20)->get($this->getApiUrl() . '/v1/pay/invoices/' . rawurlencode($invoiceCode));

        if (!$response->successful()) {
            return null;
        }

        $data = $response->json();
        return is_array($data) ? $data : null;
    }

    /**
     * Handle incoming OxPay webhooks with strict HMAC-SHA256 verification.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function webhook(Request $request): JsonResponse
    {
        $rawBody       = (string) $request->getContent();
        $eventHeader   = trim((string) $request->header('X-OxPay-Event', ''));
        $timestamp     = trim((string) $request->header('X-OxPay-Timestamp', ''));
        $signature     = trim((string) $request->header('X-OxPay-Signature', ''));
        $webhookSecret = trim((string) $this->config('webhook_secret'));

        if ($webhookSecret === '') {
            return response()->json(['ok' => false, 'error' => 'Webhook secret is not configured'], 401);
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $webhookSecret);
        if ($signature === '' || !hash_equals($expected, $signature)) {
            Log::warning('OxPay Paymenter webhook HMAC verification failed', [
                'timestamp' => $timestamp,
                'event'     => $eventHeader,
            ]);
            return response()->json(['ok' => false, 'error' => 'Invalid HMAC signature'], 401);
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return response()->json(['ok' => false, 'error' => 'Invalid JSON payload'], 400);
        }

        $event = $eventHeader !== '' ? $eventHeader : trim((string) ($data['event'] ?? ''));
        if ($event === 'webhook.test') {
            return response()->json([
                'ok'      => true,
                'message' => 'OxPay Paymenter webhook verified',
            ], 200);
        }

        $inv = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : [];

        $rawOrderId = !empty($inv['externalOrderId'])
            ? (string) $inv['externalOrderId']
            : (string) ($inv['orderId'] ?? '');
        $invoiceId  = (int) $rawOrderId;

        $invoice = $invoiceId > 0 ? Invoice::find($invoiceId) : null;
        if (!$invoice) {
            return response()->json(['ok' => false, 'error' => 'Invoice not found'], 404);
        }

        $status        = strtoupper(trim((string) ($inv['status'] ?? '')));
        $invoiceCode   = trim((string) ($inv['invoiceCode'] ?? ''));
        $txHash        = trim((string) ($inv['txHash'] ?? ''));
        $transactionId = $txHash !== '' ? $txHash : $invoiceCode;
        $symbol        = trim((string) ($inv['symbol'] ?? ''));
        $received      = trim((string) ($inv['receivedCrypto'] ?? ''));

        $paidAmount = 0.0;
        if (isset($inv['fiatAmount']) && is_numeric($inv['fiatAmount'])) {
            $paidAmount = (float) $inv['fiatAmount'];
        } elseif (isset($inv['amount']) && is_numeric($inv['amount'])) {
            $paidAmount = (float) $inv['amount'];
        } else {
            $paidAmount = (float) $invoice->remaining;
        }

        if ($status === 'PAID' || $status === 'OVERPAID') {
            // Idempotency guard: skip if invoice is already paid or tx was already recorded.
            $alreadyRecorded = $transactionId !== ''
                && method_exists($invoice, 'transactions')
                && $invoice->transactions()->where('transaction_id', $transactionId)->exists();

            if ($invoice->status !== Invoice::STATUS_PAID && !$alreadyRecorded) {
                ExtensionHelper::addPayment(
                    $invoice->id,
                    'OxPay',
                    $paidAmount,
                    null,
                    $transactionId
                );
                Log::info('OxPay Paymenter invoice marked paid', [
                    'invoice_id'  => $invoice->id,
                    'status'      => $status,
                    'tx_hash'     => $transactionId,
                    'received'    => $received,
                    'symbol'      => $symbol,
                ]);
            }
        } elseif ($status === 'PARTIALLY_PAID') {
            Log::warning('OxPay Paymenter partial payment received', [
                'invoice_id'   => $invoice->id,
                'invoice_code' => $invoiceCode,
                'tx_hash'      => $txHash,
                'received'     => $received,
                'symbol'       => $symbol,
            ]);
        } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
            Log::info('OxPay Paymenter invoice ' . strtolower($status), [
                'invoice_id'   => $invoice->id,
                'invoice_code' => $invoiceCode,
                'status'       => $status,
            ]);
        }

        return response()->json(['ok' => true], 200);
    }

    /**
     * Resolve normalized OxPay API base URL.
     */
    private function getApiUrl(): string
    {
        $url = rtrim(trim((string) $this->config('api_url')), '/');
        return $url !== '' ? $url : 'https://oxwallet.app';
    }
}
