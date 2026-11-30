<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * An error whose message is safe to show to the user:
 *   throw new AppError('Insufficient wallet balance.');
 * Laravel turns it into the JSON response { "error": "..." }.
 */
class AppError extends Exception
{
    public function __construct(string $message, public int $status = 400)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->getMessage()], $this->status);
    }

    /** These are normal user mistakes, not bugs — keep them out of the error log. */
    public function report(): bool
    {
        return true;
    }
}
