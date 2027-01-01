<?php

namespace App\Models;

use App\Enums\PostReplyKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['post_report_id', 'user_id', 'kind', 'body', 'photo_path'])]
class PostReportReply extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PostReplyKind::class,
        ];
    }

    /**
     * @return BelongsTo<PostReport, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(PostReport::class, 'post_report_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
