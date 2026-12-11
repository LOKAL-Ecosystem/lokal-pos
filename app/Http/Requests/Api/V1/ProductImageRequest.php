<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class ProductImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CatalogManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Checked by content, not by file name. SVG is refused: it can carry script.
        return [
            'image' => ['required', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(2048), 'dimensions:max_width=4000,max_height=4000'],
        ];
    }
}
