<?php

declare(strict_types=1);

namespace Yard\ConfigExpander\Tests\Media;

use Yard\ConfigExpander\Media\MediaServiceProvider;

class FakeEditorClass
{
	public static function supports_mime_type(string $mimeType): bool
	{
		return in_array($mimeType, $GLOBALS['editor_supports'] ?? [], true);
	}
}

class FakeEditor
{
	public function __construct(
		private string $file,
		private int $width,
		private int $height,
		private int $savedBytes,
		private bool $rotate = false,
	) {
	}

	public function maybe_exif_rotate(): bool
	{
		return $this->rotate;
	}

	/**
	 * @return array{width: int, height: int}
	 */
	public function get_size(): array
	{
		return ['width' => $this->width, 'height' => $this->height];
	}

	public function resize(int $maxWidth, int $maxHeight): bool
	{
		$ratio = min($maxWidth / $this->width, $maxHeight / $this->height);
		$this->width = (int) round($this->width * $ratio);
		$this->height = (int) round($this->height * $ratio);

		return true;
	}

	public function generate_filename(string $suffix): string
	{
		return (string) preg_replace('/(\.\w+)$/', "-{$suffix}$1", $this->file);
	}

	/**
	 * @return array{path: string, width: int, height: int, mime-type: string}
	 */
	public function save(string $filename, string $mimeType): array
	{
		file_put_contents($filename, str_repeat('x', $this->savedBytes));

		return ['path' => $filename, 'width' => $this->width, 'height' => $this->height, 'mime-type' => $mimeType];
	}
}

beforeEach(function () {
	$this->provider = new MediaServiceProvider($this->app);
	$this->dir = sys_get_temp_dir() . '/config-expander-media-' . uniqid();
	mkdir($this->dir);
	$this->upload = $this->dir . '/photo.jpg';
	file_put_contents($this->upload, str_repeat('x', 1000));
});

afterEach(function () {
	array_map('unlink', glob($this->dir . '/*') ?: []);
	rmdir($this->dir);
	unset($GLOBALS['editor_supports'], $GLOBALS['image_editor_class'], $GLOBALS['image_editor']);
});

test('outputFormats stores jpeg, heic and png sizes as webp when the editor supports it', function () {
	$GLOBALS['image_editor_class'] = FakeEditorClass::class;
	$GLOBALS['editor_supports'] = ['image/webp'];

	expect($this->provider->outputFormats(['image/heic' => 'image/jpeg'], null, 'image/jpeg'))
		->toBe(['image/heic' => 'image/jpeg', 'image/jpeg' => 'image/webp'])
		->and($this->provider->outputFormats([], null, 'image/heic'))->toBe(['image/heic' => 'image/webp'])
		->and($this->provider->outputFormats([], null, 'image/png'))->toBe(['image/png' => 'image/webp']);
});

test('outputFormats leaves sizes alone when the editor cannot write webp', function () {
	$GLOBALS['image_editor_class'] = FakeEditorClass::class;
	$GLOBALS['editor_supports'] = ['image/avif'];

	expect($this->provider->outputFormats([], null, 'image/jpeg'))->toBe([]);

	$GLOBALS['image_editor_class'] = false;

	expect($this->provider->outputFormats([], null, 'image/jpeg'))->toBe([]);
});

test('outputFormats leaves the uploaded file and other types in their own format', function () {
	$GLOBALS['image_editor_class'] = FakeEditorClass::class;
	$GLOBALS['editor_supports'] = ['image/webp'];

	expect($this->provider->outputFormats([], '/uploads/photo.jpg', 'image/jpeg'))->toBe([])
		->and($this->provider->outputFormats([], null, 'image/gif'))->toBe([]);
});

test('quality lowers webp only', function () {
	expect($this->provider->quality(82, 'image/webp'))->toBe(75)
		->and($this->provider->quality(82, 'image/jpeg'))->toBe(82)
		->and($this->provider->quality(82, 'image/avif'))->toBe(82);
});

test('skipLargestSizes drops only the 1536 and 2048 sizes', function () {
	$sizes = ['medium', 'large', '1536x1536', '2048x2048', 'card'];

	expect($this->provider->skipLargestSizes($sizes))->toBe(['medium', 'large', 'card']);
});

test('shrinkUpload leaves other files alone', function () {
	$upload = ['file' => $this->dir . '/doc.pdf', 'url' => 'https://example.com/doc.pdf', 'type' => 'application/pdf'];

	expect($this->provider->shrinkUpload($upload))->toBe($upload);
});

test('shrinkUpload replaces a large upload with a resized copy in its own format', function () {
	$GLOBALS['image_editor'] = new FakeEditor($this->upload, 4000, 3000, 2000);
	$upload = ['file' => $this->upload, 'url' => 'https://example.com/photo.jpg', 'type' => 'image/jpeg'];

	expect($this->provider->shrinkUpload($upload))->toBe($upload)
		->and(filesize($this->upload))->toBe(2000)
		->and(glob($this->dir . '/*'))->toBe([$this->upload]);
});

test('shrinkUpload keeps a re-encoded upload only when it is smaller', function () {
	$upload = ['file' => $this->upload, 'url' => 'https://example.com/photo.jpg', 'type' => 'image/jpeg'];

	$GLOBALS['image_editor'] = new FakeEditor($this->upload, 1600, 900, 2000);
	$this->provider->shrinkUpload($upload);

	expect(filesize($this->upload))->toBe(1000)
		->and(glob($this->dir . '/*'))->toBe([$this->upload]);

	$GLOBALS['image_editor'] = new FakeEditor($this->upload, 1600, 900, 500);
	$this->provider->shrinkUpload($upload);

	expect(filesize($this->upload))->toBe(500);
});

test('shrinkUpload keeps a rotated upload even when it grew', function () {
	$GLOBALS['image_editor'] = new FakeEditor($this->upload, 1600, 900, 2000, true);

	$this->provider->shrinkUpload(['file' => $this->upload, 'url' => 'https://example.com/photo.jpg', 'type' => 'image/jpeg']);

	expect(filesize($this->upload))->toBe(2000);
});
