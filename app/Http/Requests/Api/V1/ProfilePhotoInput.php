<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** A profile photo: the framed square, and the whole picture it was framed from. */
class ProfilePhotoInput extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            /** The whole picture, to frame it again later. */
            'original' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:15360'],
            /** Another part of the same picture. */
            'reframed' => ['nullable', 'boolean'],
            /** The part of the whole picture that is shown, each number 0 to 1. */
            'frame' => ['nullable', 'array:x,y,width,height'],
            'frame.x' => ['required_with:frame', 'numeric', 'between:0,1'],
            'frame.y' => ['required_with:frame', 'numeric', 'between:0,1'],
            'frame.width' => ['required_with:frame', 'numeric', 'between:0,1'],
            'frame.height' => ['required_with:frame', 'numeric', 'between:0,1'],
        ];
    }

    /** @return array{x: float, y: float, width: float, height: float}|null */
    public function frame(): ?array
    {
        $frame = $this->validated('frame');

        return $frame ? ['x' => (float) $frame['x'], 'y' => (float) $frame['y'], 'width' => (float) $frame['width'], 'height' => (float) $frame['height']] : null;
    }
}
