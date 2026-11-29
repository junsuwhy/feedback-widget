<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 送出紀錄（SPEC §10）。
 *
 * @property string $id
 * @property string $site
 * @property string $reporter_id
 * @property string $reporter_name
 * @property ?string $reporter_email
 * @property string $title
 * @property string $type
 * @property string $page_url
 * @property ?array $payload_json
 * @property ?string $image_url
 * @property ?string $image_backup_path
 * @property string $status
 * @property ?int $issue_number
 * @property ?string $issue_url
 * @property int $attempts
 * @property ?string $last_error
 */
class Submission extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CREATED = 'created';
    public const STATUS_FAILED = 'failed';

    protected $table = 'feedback_submissions';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'payload_json' => 'array',
        'issue_number' => 'integer',
        'attempts' => 'integer',
    ];

    public function getConnectionName()
    {
        return config('feedback-widget.database_connection') ?? parent::getConnectionName();
    }
}
