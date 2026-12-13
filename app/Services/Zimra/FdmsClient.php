<?php

namespace App\Services\Zimra;

use App\Models\ZimraDevice;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Talks to ZIMRA's Fiscal Device Gateway for one business's device. Device calls present the device certificate (mutual TLS). */
class FdmsClient
{
    public function __construct(private readonly ZimraDevice $device) {}

    public function registerDevice(string $csrPem, string $activationKey): string
    {
        $r = $this->send('POST', "/Public/v1/{$this->id()}/RegisterDevice", ['certificateRequest' => $csrPem, 'activationKey' => $activationKey], false);

        return (string) ($r['certificate'] ?? throw new FdmsException('ZIMRA did not send a certificate back.'));
    }

    /** @return array<string, mixed> */
    public function getConfig(): array
    {
        return $this->send('GET', "/Device/v1/{$this->id()}/GetConfig");
    }

    /** @return array<string, mixed> */
    public function getStatus(): array
    {
        return $this->send('GET', "/Device/v1/{$this->id()}/GetStatus");
    }

    /** @return array<string, mixed> */
    public function openDay(string $openedAt): array
    {
        return $this->send('POST', "/Device/v1/{$this->id()}/OpenDay", ['fiscalDayOpened' => $openedAt]);
    }

    /**
     * @param  list<array<string, mixed>>  $counters
     * @param  array{hash: string, signature: string}  $signature
     * @return array<string, mixed>
     */
    public function closeDay(int $dayNo, array $counters, array $signature, int $receiptCounter): array
    {
        return $this->send('POST', "/Device/v1/{$this->id()}/CloseDay", [
            'fiscalDayNo' => $dayNo, 'fiscalDayCounters' => $counters, 'fiscalDayDeviceSignature' => $signature, 'receiptCounter' => $receiptCounter,
        ]);
    }

    /**
     * @param  array<string, mixed>  $receipt
     * @return array<string, mixed>
     */
    public function submitReceipt(array $receipt): array
    {
        return $this->send('POST', "/Device/v1/{$this->id()}/SubmitReceipt", ['receipt' => $receipt]);
    }

    private function id(): int
    {
        return (int) $this->device->device_id;
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, ?array $body = null, bool $mtls = true): array
    {
        if ($this->device->environment === 'simulator') {
            [$status, $json] = app(ZimraSimulator::class)->handle($method, $path, $body ?? []);

            return $this->read($status, $json);
        }

        $files = [];

        try {
            $options = ['verify' => true];

            if ($mtls) {
                $files = $this->clientCertificateFiles();
                $options += ['cert' => $files[0], 'ssl_key' => $files[1]];
            }

            $http = Http::baseUrl((string) config('zimra.urls.'.$this->device->environment))->timeout((int) config('zimra.timeout'))
                ->acceptJson()->withOptions($options)
                ->withHeaders(['DeviceModelName' => (string) $this->device->model_name, 'DeviceModelVersion' => (string) $this->device->model_version]);

            /** @var Response $response */
            $response = $method === 'GET' ? $http->get($path) : $http->asJson()->post($path, $body ?? []);
        } catch (ConnectionException $e) {
            throw new FdmsException('ZIMRA could not be reached: '.$e->getMessage(), 0, null, true);
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }

        return $this->read($response->status(), $response->json() ?? []);
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function read(int $status, array $json): array
    {
        if ($status >= 200 && $status < 300) {
            return $json;
        }

        $message = (string) ($json['title'] ?? $json['detail'] ?? $json['message'] ?? "ZIMRA answered with status {$status}.");
        $errors = isset($json['errors']) && is_array($json['errors']) ? ' '.json_encode($json['errors']) : '';

        throw new FdmsException($message.$errors, $status, isset($json['errorCode']) ? (string) $json['errorCode'] : null, $status >= 500 || in_array($status, [408, 429], true));
    }

    /**
     * Guzzle wants files for the client certificate; they live for one request.
     *
     * @return array{0: string, 1: string}
     */
    private function clientCertificateFiles(): array
    {
        if (! $this->device->isRegistered()) {
            throw new FdmsException('This device is not registered with ZIMRA yet.');
        }

        $dir = storage_path('app/zimra-tmp');
        is_dir($dir) || @mkdir($dir, 0700, true);
        $cert = tempnam($dir, 'c');
        $key = tempnam($dir, 'k');

        try {
            file_put_contents($cert, (string) $this->device->certificate);
            file_put_contents($key, (string) $this->device->private_key);
            @chmod($key, 0600);
        } catch (Throwable $e) {
            @unlink($cert);
            @unlink($key);
            throw $e;
        }

        return [$cert, $key];
    }
}
