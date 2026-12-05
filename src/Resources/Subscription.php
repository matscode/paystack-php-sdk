<?php

namespace Matscode\Paystack\Resources;

use GuzzleHttp\Exception\GuzzleException;
use Matscode\Paystack\Exceptions\InvalidArgumentException;
use Matscode\Paystack\Exceptions\JsonException;
use stdClass;

class Subscription extends BaseResource
{
    /**
     * Create a subscription on Paystack.
     *
     * @link https://paystack.com/docs/api/#subscription-create
     *
     * @throws GuzzleException
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    public function create(array $data): stdClass
    {
        if (! ($data['customer'] ?? null) || ! ($data['plan'] ?? null)) {
            throw new InvalidArgumentException('(customer) and (plan) are required to create a subscription!');
        }

        return $this->httpClient->postJson($this->path(), [
            'json' => $data,
        ]);
    }

    /**
     * List all subscriptions.
     *
     * @link https://paystack.com/docs/api/#subscription-list
     *
     * @throws GuzzleException
     * @throws JsonException
     */
    public function list(int $numberOfRecords = 50, int $page = 1, array $otherOptions = []): stdClass
    {
        $query = http_build_query($otherOptions + [
            'perPage' => $numberOfRecords,
            'page' => $page,
        ]);

        return $this->httpClient->getJson($this->path().'?'.$query);
    }

    /**
     * Fetch subscription details by code or ID.
     *
     * @link https://paystack.com/docs/api/#subscription-fetch
     *
     * @throws GuzzleException
     * @throws JsonException
     */
    public function fetch(string $codeOrId): stdClass
    {
        return $this->httpClient->getJson($this->path($codeOrId));
    }

    /**
     * Disable a subscription.
     *
     * @link https://paystack.com/docs/api/#subscription-disable
     *
     * @throws GuzzleException
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    public function disable(array $data): stdClass
    {
        if (! ($data['code'] ?? null) || ! ($data['token'] ?? null)) {
            throw new InvalidArgumentException('(code) and (token) are required to disable a subscription!');
        }

        return $this->httpClient->postJson($this->path('disable'), [
            'json' => $data,
        ]);
    }

    /**
     * Enable a subscription.
     *
     * @link https://paystack.com/docs/api/#subscription-enable
     *
     * @throws GuzzleException
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    public function enable(array $data): stdClass
    {
        if (! ($data['code'] ?? null) || ! ($data['token'] ?? null)) {
            throw new InvalidArgumentException('(code) and (token) are required to enable a subscription!');
        }

        return $this->httpClient->postJson($this->path('enable'), [
            'json' => $data,
        ]);
    }

    /**
     * Generate a link for updating the card on a subscription.
     *
     * @link https://paystack.com/docs/api/subscription/#manage-link
     *
     * @throws GuzzleException
     * @throws JsonException
     */
    // Spec: Name method generateManageLink to match Paystack /subscription/{code}/manage/link endpoint.
    public function generateManageLink(string $code): stdClass
    {
        return $this->httpClient->getJson($this->path($code.'/manage/link'));
    }

    /**
     * Email a customer a link for updating the card on their subscription.
     *
     * @link https://paystack.com/docs/api/subscription/#send-update-link
     *
     * @throws GuzzleException
     * @throws JsonException
     */
    // Spec: Name method emailManageLink to match Paystack /subscription/{code}/manage/email endpoint.
    public function emailManageLink(string $code): stdClass
    {
        return $this->httpClient->postJson($this->path($code.'/manage/email'));
    }
}
