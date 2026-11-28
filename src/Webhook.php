<?php

namespace Matscode\Paystack;

use JsonException as PhpJsonException;
use Matscode\Paystack\Enums\WebhookEvent;
use Matscode\Paystack\Exceptions\InvalidSignatureException;
use Matscode\Paystack\Exceptions\InvalidWebhookPayloadException;
use Matscode\Paystack\Exceptions\JsonException;
use Matscode\Paystack\Utility\Helpers;
use stdClass;

final class Webhook
{
    /** @var list<string> */
    private array $webhookSecrets = [];

    private ?string $integrationSecret = null;
    private int $toleranceSeconds = 300;
    private bool $supportLegacySignature = false;

    private string $rawBody = '';
    private string $eventName = '';
    private ?WebhookEvent $webhookEventObject = null;
    private ?int $eventTimestamp = null;
    private stdClass $payloadObject;
    private stdClass $dataObject;

    /**
     * @param string|list<string> $secrets
     * @param array{
     *     toleranceSeconds?: int,
     *     supportLegacySignature?: bool
     * } $options
     */
    public function __construct(
        string|array $secrets,
        array $options = [],
    ) {
        $this->toleranceSeconds = array_key_exists('toleranceSeconds', $options)
            ? (int) $options['toleranceSeconds']
            : 300;

        $this->supportLegacySignature = array_key_exists('supportLegacySignature', $options)
            ? (bool) $options['supportLegacySignature']
            : false;

        $this->classifySecrets(is_array($secrets) ? $secrets : [$secrets]);

        $this->payloadObject = new stdClass();
        $this->dataObject = new stdClass();
    }

    /**
     * Verify signature and parse the incoming webhook payload, returning $this for chaining.
     *
     * @param array<string, mixed>|null $headers
     * @throws InvalidSignatureException|InvalidWebhookPayloadException|JsonException
     */
    public function handleRequest(?string $rawBody = null, ?array $headers = null): self
    {
        $body = $rawBody ?? $this->readInputBody();
        if ($body === '') {
            throw new InvalidWebhookPayloadException('Webhook payload is empty.');
        }

        $signatureHeaders = $this->getSignatureHeaders($headers);
        $timestamp = $this->verifySignature($body, $signatureHeaders);

        $decoded = Helpers::JSONStringToObj($body);

        $event = isset($decoded->event) && is_string($decoded->event) ? trim($decoded->event) : '';
        if ($event === '' || ! isset($decoded->data) || ! ($decoded->data instanceof stdClass)) {
            throw new InvalidWebhookPayloadException('Webhook payload must contain event and data.');
        }

        $matchedEvent = WebhookEvent::tryFrom($event);
        if ($matchedEvent === null) {
            throw new InvalidWebhookPayloadException("Unknown Paystack webhook event: {$event}");
        }

        $this->rawBody = $body;
        $this->eventName = $event;
        $this->webhookEventObject = $matchedEvent;
        $this->eventTimestamp = $timestamp;
        $this->payloadObject = $decoded;
        $this->dataObject = $decoded->data;

        return $this;
    }

    public function event(): string
    {
        return $this->eventName;
    }

    public function webhookEvent(): ?WebhookEvent
    {
        return $this->webhookEventObject;
    }

    public function timestamp(): ?int
    {
        return $this->eventTimestamp;
    }

    public function payload(): stdClass
    {
        return $this->payloadObject;
    }

    public function data(): stdClass
    {
        return $this->dataObject;
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    public function idempotencyKey(): string
    {
        $cleanedPayload = preg_replace('/[\x00-\x1F\x7F\p{C}]+/u', '', $this->rawBody);
        $normalizedBody = is_string($cleanedPayload) && $cleanedPayload !== ''
            ? $cleanedPayload
            : $this->rawBody;

        return 'paystack:' . $this->eventName . ':' . hash('sha256', $this->eventName . '|' . $normalizedBody);
    }

    /**
     * Terminating helper for a successful JSON webhook response.
     *
     * @param array<string, mixed> $extra
     * @param array<string, string> $headers
     * @throws JsonException
     */
    public function success(
        string $message = 'Webhook received',
        int $status = 200,
        array $extra = [],
        array $headers = [],
    ): string {
        $payload = array_merge([
            'status' => true,
            'message' => $message,
        ], $extra);

        return $this->response('success', $payload, $status, $headers);
    }

    /**
     * Terminating helper for a failed JSON webhook response.
     *
     * @param array<string, mixed> $extra
     * @param array<string, string> $headers
     * @throws JsonException
     */
    public function failure(
        string $message = 'Webhook failed',
        int $status = 400,
        array $extra = [],
        array $headers = [],
    ): string {
        $payload = array_merge([
            'status' => false,
            'message' => $message,
        ], $extra);

        return $this->response('failure', $payload, $status, $headers);
    }

    /**
     * @param array<mixed> $secrets
     */
    private function classifySecrets(array $secrets): void
    {
        $webhookSecrets = [];

        foreach ($secrets as $secret) {
            if (! is_string($secret)) {
                continue;
            }

            $trimmed = trim($secret);
            if ($trimmed === '') {
                continue;
            }

            if (str_starts_with($trimmed, 'whsec_')) {
                $webhookSecrets[] = $trimmed;
            } elseif (str_starts_with($trimmed, 'sk_')) {
                $this->integrationSecret = $trimmed;
            }
        }

        $this->webhookSecrets = array_values(array_unique($webhookSecrets));
    }

    /**
     * Emit a JSON webhook response and return the encoded JSON string.
     *
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     * @throws JsonException
     */
    private function response(
        string $type,
        array $payload,
        int $status,
        array $headers = [],
    ): string {
        $body = array_merge([
            'type' => $type,
        ], $payload);

        try {
            $json = json_encode($body, JSON_THROW_ON_ERROR);
        } catch (PhpJsonException $e) {
            throw new JsonException('Failed to encode webhook response as JSON.', 0, $e);
        }

        if (! headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json');

            foreach ($headers as $name => $value) {
                if (strtolower($name) !== 'content-type') {
                    header($name . ': ' . $value);
                }
            }
        }

        echo $json;

        return $json;
    }

    private function readInputBody(): string
    {
        $content = @file_get_contents('php://input');

        return is_string($content) ? $content : '';
    }

    /**
     * Extract and normalize only the Paystack signature headers needed for verification.
     *
     * @param array<string, mixed>|null $headers
     * @return array{paystack-signature: string, x-paystack-signature: string}
     */
    private function getSignatureHeaders(?array $headers): array
    {
        $result = [
            'paystack-signature' => '',
            'x-paystack-signature' => '',
        ];

        $targets = ['paystack-signature', 'x-paystack-signature'];

        if ($headers !== null) {
            foreach ($headers as $key => $value) {
                if (! is_string($key) && ! is_int($key)) {
                    continue;
                }

                $lowerKey = strtolower((string) $key);
                if (! in_array($lowerKey, $targets, true)) {
                    continue;
                }

                if (is_array($value)) {
                    $parts = array_values(array_filter(
                        array_map(
                            static fn ($item) => is_scalar($item) ? trim((string) $item) : '',
                            $value,
                        ),
                        static fn ($item) => $item !== '',
                    ));
                    $result[$lowerKey] = implode(', ', $parts);
                } elseif (is_scalar($value)) {
                    $result[$lowerKey] = trim((string) $value);
                }
            }

            return $result;
        }

        if (function_exists('getallheaders')) {
            $allHeaders = getallheaders();
            if (is_array($allHeaders)) {
                foreach ($allHeaders as $key => $value) {
                    if (! is_string($key) && ! is_int($key)) {
                        continue;
                    }

                    $lowerKey = strtolower((string) $key);
                    if (! in_array($lowerKey, $targets, true)) {
                        continue;
                    }

                    if (is_array($value)) {
                        $parts = array_values(array_filter(
                            array_map(
                                static fn ($item) => is_scalar($item) ? trim((string) $item) : '',
                                $value,
                            ),
                            static fn ($item) => $item !== '',
                        ));
                        $result[$lowerKey] = implode(', ', $parts);
                    } elseif (is_scalar($value)) {
                        $result[$lowerKey] = trim((string) $value);
                    }
                }

                return $result;
            }
        }

        $serverMap = [
            'HTTP_PAYSTACK_SIGNATURE' => 'paystack-signature',
            'HTTP_X_PAYSTACK_SIGNATURE' => 'x-paystack-signature',
        ];

        foreach ($serverMap as $serverKey => $headerName) {
            if (isset($_SERVER[$serverKey]) && is_scalar($_SERVER[$serverKey])) {
                $result[$headerName] = trim((string) $_SERVER[$serverKey]);
            }
        }

        return $result;
    }

    /**
     * Returns the verified timestamp for Paystack-Signature, or null for legacy X-Paystack-Signature.
     *
     * @param array{paystack-signature: string, x-paystack-signature: string} $headers
     * @throws InvalidSignatureException
     */
    private function verifySignature(string $rawBody, array $headers): ?int
    {
        $paystackSig = $headers['paystack-signature'];
        if ($paystackSig !== '') {
            if ($this->webhookSecrets === []) {
                throw new InvalidSignatureException('Webhook signing secrets list is empty.');
            }

            $timestamp = $this->verifySignedHeader($rawBody, $paystackSig);
            if ($timestamp === null) {
                throw new InvalidSignatureException('Invalid Paystack-Signature header.');
            }

            return $timestamp;
        }

        if ($this->supportLegacySignature && $this->webhookSecrets === []) {
            $legacySig = $headers['x-paystack-signature'];
            if ($legacySig !== '' && $this->integrationSecret !== null) {
                $expected = hash_hmac('sha512', $rawBody, $this->integrationSecret);
                if (! hash_equals($expected, $legacySig)) {
                    throw new InvalidSignatureException('Invalid X-Paystack-Signature header.');
                }

                return null;
            }
        }

        throw new InvalidSignatureException('Missing or unverifiable webhook signature.');
    }

    private function verifySignedHeader(string $rawBody, string $headerValue): ?int
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $headerValue) as $segment) {
            $segment = trim($segment);
            if ($segment === '' || ! str_contains($segment, '=')) {
                continue;
            }

            [$k, $v] = explode('=', $segment, 2);
            $k = trim($k);
            $v = trim($v);

            if ($k === 't') {
                if ($timestamp !== null || ! preg_match('/^[0-9]+$/D', $v)) {
                    return null;
                }
                $timestamp = (int) $v;
            } elseif ($k === 'v1' && $v !== '') {
                $parts = explode(':', $v, 2);
                $hex = count($parts) === 2 ? trim($parts[1]) : trim($v);
                if (preg_match('/^[0-9a-f]{128}$/', strtolower($hex)) === 1) {
                    $signatures[] = strtolower($hex);
                }
            }
        }

        if ($timestamp === null || $signatures === []) {
            return null;
        }

        if ($this->toleranceSeconds > 0 && abs(time() - $timestamp) > $this->toleranceSeconds) {
            return null;
        }

        $signedBase = $timestamp . '.' . $rawBody;

        foreach ($this->webhookSecrets as $secret) {
            $expected = strtolower(hash_hmac('sha512', $signedBase, $secret));
            foreach ($signatures as $candidate) {
                if (hash_equals($expected, $candidate)) {
                    return $timestamp;
                }
            }
        }

        return null;
    }
}