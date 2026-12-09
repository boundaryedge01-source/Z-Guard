<?php

namespace App\Domain\Attendance;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Absen ditolak dengan alasan yang bisa ditampilkan ke pegawai.
 */
class AttendanceException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'reason' => $this->reason,
            ...$this->context,
        ], 422);
    }
}
