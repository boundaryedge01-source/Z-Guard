<?php

namespace App\Domain\Patrol;

use App\Domain\Attendance\AttendanceException;

/**
 * Pindai patroli ditolak dengan alasan yang bisa ditampilkan ke petugas (JSON 422, sama seperti absen).
 */
class PatrolException extends AttendanceException {}
