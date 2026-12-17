<?php

namespace App\Domain\Ledger;

use RuntimeException;

/**
 * Pelanggaran aturan pembukuan; pesannya aman ditampilkan ke pengguna.
 */
class LedgerException extends RuntimeException {}
