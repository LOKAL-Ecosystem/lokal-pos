<?php

namespace App\Domain\Finance\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A file kept on the private disk and shown only through an authorized route.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property int $uploaded_by
 */
class Attachment extends Model
{
    protected $guarded = [];
}
