<?php

declare(strict_types=1);

namespace Yard\ConfigExpander\Media;

use Illuminate\Support\ServiceProvider;

class MediaServiceProvider extends ServiceProvider
{
	private const WEBP_QUALITY = 75;

	private const SIZE_SOURCES = ['image/jpeg', 'image/png', 'image/heic', 'image/heif'];

	public function boot(): void
	{
		add_filter('wp_handle_upload', [$this, 'shrinkUpload']);
		add_filter('image_editor_output_format', [$this, 'outputFormats'], 10, 3);
		add_filter('wp_editor_set_quality', [$this, 'quality'], 10, 2);
		add_filter('intermediate_image_sizes', [$this, 'skipLargestSizes']);
	}

	/**
	 * Re-encode an uploaded JPEG or PNG in its own format, no larger than big_image_size_threshold,
	 * so the file people download is the type they uploaded without being needlessly big.
	 * WordPress then has no reason to keep a separate scaled copy.
	 *
	 * @param array<string, string> $upload
	 *
	 * @return array<string, string>
	 */
	public function shrinkUpload(array $upload): array
	{
		$file = $upload['file'] ?? '';
		$type = $upload['type'] ?? '';

		if (! in_array($type, ['image/jpeg', 'image/png'], true)) {
			return $upload;
		}

		$editor = wp_get_image_editor($file);

		if (is_wp_error($editor)) {
			return $upload;
		}

		// Saving drops the EXIF orientation, so apply it first.
		$rotated = true === $editor->maybe_exif_rotate();
		$size = $editor->get_size();
		$threshold = (int) apply_filters('big_image_size_threshold', 2560, [$size['width'], $size['height']], $file, 0);
		$resized = 0 < $threshold
			&& max($size['width'], $size['height']) > $threshold
			&& true === $editor->resize($threshold, $threshold);

		$saved = $editor->save($editor->generate_filename('shrunk'), $type);

		if (is_wp_error($saved)) {
			return $upload;
		}

		if ($rotated || $resized || filesize($saved['path']) < filesize($file)) {
			rename($saved['path'], $file);
		} else {
			wp_delete_file($saved['path']);
		}

		return $upload;
	}

	/**
	 * Store the sizes WordPress generates as WebP. Core saves those without a file name; the
	 * uploaded file itself keeps its format.
	 *
	 * @param array<string, string> $formats
	 *
	 * @return array<string, string>
	 */
	public function outputFormats(array $formats, ?string $filename = null, ?string $mimeType = null): array
	{
		if (null !== $filename || ! in_array($mimeType, self::SIZE_SOURCES, true)) {
			return $formats;
		}

		/**
		 * The editor WordPress picks for this image: no output format guided that choice.
		 *
		 * @var class-string<\WP_Image_Editor>|false $editor
		 */
		$editor = _wp_image_editor_choose(['mime_type' => $mimeType]);

		if (false !== $editor && $editor::supports_mime_type('image/webp')) {
			$formats[$mimeType] = 'image/webp';
		}

		return $formats;
	}

	public function quality(int $quality, string $mimeType): int
	{
		return 'image/webp' === $mimeType ? self::WEBP_QUALITY : $quality;
	}

	/**
	 * Uploads, image edits and regeneration all read this list.
	 *
	 * @param string[] $sizes
	 *
	 * @return string[]
	 */
	public function skipLargestSizes(array $sizes): array
	{
		return array_values(array_diff($sizes, ['1536x1536', '2048x2048']));
	}
}
