<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum AdsenseFormat: string implements HasDescription, HasLabel
{
    case Responsive = 'responsive';
    case InArticle = 'in_article';
    case InFeed = 'in_feed';
    case Multiplex = 'multiplex';
    case Fixed = 'fixed';

    /** Return the human-readable format label. */
    public function getLabel(): string
    {
        return match ($this) {
            self::Responsive => __('Display (responsive)'),
            self::InArticle => __('In-article'),
            self::InFeed => __('In-feed'),
            self::Multiplex => __('Multiplex'),
            self::Fixed => __('Fixed size'),
        };
    }

    /** Return a short description of where this format fits. */
    public function getDescription(): string
    {
        return match ($this) {
            self::Responsive => __('Adapts to the container width. Works almost anywhere.'),
            self::InArticle => __('Native-style unit placed between paragraphs.'),
            self::InFeed => __('Matches the look of a list or feed. Needs the layout key from AdSense.'),
            self::Multiplex => __('Grid of content-recommendation style ads.'),
            self::Fixed => __('Exact width × height in pixels.'),
        };
    }

    /**
     * Build the <ins class="adsbygoogle"> attributes for this format (excluding client and slot).
     *
     * @return array<string, string>
     */
    public function attributes(?string $layoutKey = null, ?int $width = null, ?int $height = null): array
    {
        return match ($this) {
            self::Fixed => [
                'style' => sprintf('display:inline-block;width:%dpx;height:%dpx', (int) $width, (int) $height),
            ],
            self::InArticle => [
                'style' => 'display:block; text-align:center;',
                'data-ad-layout' => 'in-article',
                'data-ad-format' => 'fluid',
            ],
            self::InFeed => array_filter([
                'style' => 'display:block',
                'data-ad-format' => 'fluid',
                'data-ad-layout-key' => $layoutKey ?? '',
            ], static fn (string $value): bool => $value !== ''),
            self::Multiplex => [
                'style' => 'display:block',
                'data-ad-format' => 'autorelaxed',
            ],
            self::Responsive => [
                'style' => 'display:block',
                'data-ad-format' => 'auto',
                'data-full-width-responsive' => 'true',
            ],
        };
    }
}
