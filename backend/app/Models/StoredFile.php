<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;

/**
 * An uploaded file (FileService). Not named File: that is a Laravel facade. Written only by FileService
 * (forceFill), never from request data, so there is nothing fillable.
 */
class StoredFile extends Model
{
    use BelongsToCompany;

    protected $table = 'files';

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
