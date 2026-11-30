<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Models;

use FeedbackWidget\Core\ImageInspector;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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
 * @property ?\Illuminate\Support\Carbon $created_at
 * @property ?\Illuminate\Support\Carbon $updated_at
 */
class Submission extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CREATED = 'created';
    public const STATUS_FAILED = 'failed';
    /** destination = local：只存在本站，不會開 issue，圖片長期保留。 */
    public const STATUS_STORED = 'stored';

    protected $table = 'feedback_submissions';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'payload_json' => 'array',
        'issue_number' => 'integer',
        'attempts' => 'integer',
    ];

    /** 圖片還在本站的磁碟上嗎？（已開成 issue 的紀錄，圖片在 GitHub，本站的備份已刪。） */
    public function hasImage(): bool
    {
        return $this->image_backup_path !== null && $this->imageDisk()->exists($this->image_backup_path);
    }

    /** 圖片的位元組；不在本站時回 null。給宿主自己的檢視頁用，權限由宿主把關。 */
    public function imageContents(): ?string
    {
        return $this->hasImage() ? $this->imageDisk()->get($this->image_backup_path) : null;
    }

    /** 圖片的 MIME type；不在本站或無法辨識時回 null。 */
    public function imageMimeType(): ?string
    {
        $bytes = $this->imageContents();

        return $bytes === null ? null : (ImageInspector::sniff($bytes)[0] ?? null);
    }

    private function imageDisk(): Filesystem
    {
        return Storage::disk(config('feedback-widget.backup_disk', 'local'));
    }

    public function getConnectionName()
    {
        return config('feedback-widget.database_connection') ?? parent::getConnectionName();
    }
}
