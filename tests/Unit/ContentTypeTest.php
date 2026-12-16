<?php

use App\Enums\MediaType;
use App\Services\Analytics\ContentType;

it('classifies a post by its media', function (array $media, ContentType $expected) {
    expect(ContentType::classify($media))->toBe($expected);
})->with([
    'no media' => [[], ContentType::Text],
    'one image' => [[MediaType::Image], ContentType::Image],
    'two images' => [[MediaType::Image, MediaType::Image], ContentType::MultipleImages],
    'four images' => [array_fill(0, 4, MediaType::Image), ContentType::MultipleImages],
    'video' => [[MediaType::Video], ContentType::Video],
    'image and video' => [[MediaType::Image, MediaType::Video], ContentType::Video],
    'images and video' => [[MediaType::Image, MediaType::Image, MediaType::Video], ContentType::Video],
]);

it('labels every type', function () {
    expect(array_map(fn (ContentType $t) => $t->label(), ContentType::cases()))
        ->toBe(['Text only', 'Single image', 'Multiple images', 'Video']);
});
