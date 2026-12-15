<?php

namespace App\Domain\Payroll;

use RuntimeException;

/**
 * Aksi penggajian ditolak dengan pesan yang bisa ditampilkan ke pengguna.
 */
class PayrollException extends RuntimeException {}
