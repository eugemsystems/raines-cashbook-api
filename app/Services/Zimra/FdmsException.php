<?php

namespace App\Services\Zimra;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** ZIMRA said no, or could not be reached. `retryable` means trying again later may work. */
class FdmsException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly ?string $errorCode = null, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['code' => $this->errorCode ?? ($this->retryable ? 'zimra_unreachable' : 'zimra_refused'), 'message' => $this->getMessage()], $this->retryable ? 502 : 422);
    }
}
