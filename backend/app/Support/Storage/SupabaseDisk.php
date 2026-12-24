<?php

namespace App\Support\Storage;

use Illuminate\Filesystem\AwsS3V3Adapter;

/**
 * Disk S3 untuk Supabase Storage. Akses file diatur per bucket (altera-privat / altera-publik),
 * bukan ACL per file, dan Supabase tidak mendukung PutObjectAcl/GetObjectAcl. Karena itu
 * mengubah atau membaca visibility di sini tidak memanggil server.
 */
class SupabaseDisk extends AwsS3V3Adapter
{
    public function setVisibility($path, $visibility)
    {
        return true;
    }

    public function getVisibility($path)
    {
        return $this->config['visibility'] ?? 'private';
    }
}
