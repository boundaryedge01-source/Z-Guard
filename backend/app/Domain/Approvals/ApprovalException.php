<?php

namespace App\Domain\Approvals;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Aksi pengajuan/approval ditolak dengan alasan yang bisa ditampilkan ke pengguna.
 */
class ApprovalException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public static function forbidden(string $message = 'Anda tidak berwenang memproses pengajuan ini.'): self
    {
        return new self('forbidden', $message, 403);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'reason' => $this->reason,
        ], $this->status);
    }
}
