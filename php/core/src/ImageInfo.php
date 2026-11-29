<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

final class ImageInfo
{
    public function __construct(
        public readonly string $mime,
        public readonly string $extension,
        public readonly int $width,
        public readonly int $height,
        public readonly int $bytes,
    ) {
    }
}
