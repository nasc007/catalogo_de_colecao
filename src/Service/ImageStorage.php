<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ApiException;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

final class ImageStorage
{
    private const MAX_UPLOAD_BYTES = 8388608;
    private const MAX_IMAGE_PIXELS = 12000000;

    public function __construct(private readonly string $root)
    {
    }

    public function store(UploadedFileInterface $upload, int $userId, int $itemId): string
    {
        if (!extension_loaded('gd')
            || !extension_loaded('fileinfo')
            || !function_exists('imagewebp')) {
            throw new RuntimeException(
                'O PHP precisa das extensões GD com suporte a WebP e fileinfo para processar imagens.'
            );
        }

        if ($upload->getError() !== UPLOAD_ERR_OK) {
            $this->throwUploadError($upload->getError());
        }

        $size = $upload->getSize();
        if ($size === null || $size > self::MAX_UPLOAD_BYTES) {
            throw new ApiException(
                413,
                'A foto deve ter no máximo 8 MB.',
                'image_too_large'
            );
        }
        if ($size < 1) {
            throw new ApiException(422, 'Selecione uma foto válida.', 'invalid_image');
        }

        $stream = $upload->getStream();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $contents = $stream->getContents();
        if ($contents === '' || strlen($contents) > self::MAX_UPLOAD_BYTES) {
            throw new ApiException(413, 'A foto deve ter no máximo 8 MB.', 'image_too_large');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        $imageInfo = @getimagesizefromstring($contents);
        if (!is_string($mimeType)
            || $imageInfo === false
            || !$this->isSupportedImage($mimeType, $imageInfo[2] ?? null)) {
            throw new ApiException(
                422,
                'Formato de imagem inválido. Use JPEG, PNG ou WebP.',
                'invalid_image'
            );
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_IMAGE_PIXELS) {
            throw new ApiException(
                422,
                'A imagem excede o limite de 12 megapixels.',
                'image_dimensions_exceeded'
            );
        }

        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            throw new ApiException(422, 'Não foi possível decodificar a imagem.', 'invalid_image');
        }

        $directory = $this->itemDirectory($userId, $itemId);
        $this->ensureDirectory($directory);

        $basename = bin2hex(random_bytes(16));
        $relativePath = sprintf('users/%d/items/%d/%s.webp', $userId, $itemId, $basename);
        $fullPath = $directory . DIRECTORY_SEPARATOR . $basename . '.webp';
        $thumbnailPath = $directory . DIRECTORY_SEPARATOR . $basename . '-thumb.webp';
        $temporaryFullPath = $fullPath . '.tmp';
        $temporaryThumbnailPath = $thumbnailPath . '.tmp';

        $fullImage = null;
        $thumbnail = null;
        try {
            $fullImage = $this->resize($source, $width, $height, 1920);
            $thumbnail = $this->resize($source, $width, $height, 480);
            if (!@imagewebp($fullImage, $temporaryFullPath, 82)
                || !@imagewebp($thumbnail, $temporaryThumbnailPath, 76)
                || !@rename($temporaryFullPath, $fullPath)
                || !@rename($temporaryThumbnailPath, $thumbnailPath)) {
                throw new RuntimeException('Não foi possível gravar as imagens processadas.');
            }
        } catch (\Throwable $exception) {
            $this->removeTemporaryFiles($temporaryFullPath, $temporaryThumbnailPath, $fullPath, $thumbnailPath);
            throw $exception;
        } finally {
            if ($fullImage instanceof \GdImage) {
                imagedestroy($fullImage);
            }
            if ($thumbnail instanceof \GdImage) {
                imagedestroy($thumbnail);
            }
            imagedestroy($source);
        }

        return $relativePath;
    }

    public function resolve(string $relativePath, int $userId, int $itemId, string $variant): ?string
    {
        $pattern = sprintf(
            '/^users\/%d\/items\/%d\/([a-f0-9]{32})\.webp$/D',
            $userId,
            $itemId
        );
        if (!preg_match($pattern, $relativePath, $matches)) {
            throw new RuntimeException('O caminho da imagem armazenado é inválido.');
        }
        if (!in_array($variant, ['full', 'thumbnail'], true)) {
            throw new ApiException(422, 'Variante de imagem inválida.', 'validation_error');
        }

        $basename = $matches[1] . ($variant === 'thumbnail' ? '-thumb' : '');
        $filename = $this->itemDirectory($userId, $itemId)
            . DIRECTORY_SEPARATOR . $basename . '.webp';
        $realPath = realpath($filename);
        $root = $this->ensureRoot();
        if ($realPath === false || !$this->isWithinRoot($realPath, $root)) {
            return null;
        }

        return $realPath;
    }

    public function remove(string $relativePath, int $userId, int $itemId): void
    {
        $pattern = sprintf(
            '/^users\/%d\/items\/%d\/([a-f0-9]{32})\.webp$/D',
            $userId,
            $itemId
        );
        if (!preg_match($pattern, $relativePath, $matches)) {
            throw new RuntimeException('O caminho da imagem armazenado é inválido.');
        }

        $directory = $this->itemDirectory($userId, $itemId);
        foreach ([$matches[1] . '.webp', $matches[1] . '-thumb.webp'] as $name) {
            $path = $directory . DIRECTORY_SEPARATOR . $name;
            if (is_file($path) && !@unlink($path)) {
                throw new RuntimeException('Não foi possível remover um arquivo de imagem.');
            }
        }
    }

    private function resize(\GdImage $source, int $sourceWidth, int $sourceHeight, int $maxSide): \GdImage
    {
        $scale = min(1, $maxSide / max($sourceWidth, $sourceHeight));
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new RuntimeException('Não foi possível preparar a imagem.');
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);
        if (!imagecopyresampled(
            $image,
            $source,
            0,
            0,
            0,
            0,
            $width,
            $height,
            $sourceWidth,
            $sourceHeight
        )) {
            imagedestroy($image);
            throw new RuntimeException('Não foi possível redimensionar a imagem.');
        }

        return $image;
    }

    private function isSupportedImage(string $mimeType, mixed $imageType): bool
    {
        return match ($mimeType) {
            'image/jpeg' => $imageType === IMAGETYPE_JPEG,
            'image/png' => $imageType === IMAGETYPE_PNG,
            'image/webp' => $imageType === IMAGETYPE_WEBP,
            default => false,
        };
    }

    private function itemDirectory(int $userId, int $itemId): string
    {
        return $this->root . DIRECTORY_SEPARATOR . 'users'
            . DIRECTORY_SEPARATOR . $userId . DIRECTORY_SEPARATOR . 'items'
            . DIRECTORY_SEPARATOR . $itemId;
    }

    private function ensureDirectory(string $directory): void
    {
        $root = $this->ensureRoot();
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Não foi possível criar o diretório de imagens.');
        }
        $realDirectory = realpath($directory);
        if ($realDirectory === false || !$this->isWithinRoot($realDirectory, $root)) {
            throw new RuntimeException('O diretório de imagens está fora do armazenamento permitido.');
        }
    }

    private function ensureRoot(): string
    {
        if (!is_dir($this->root) && !@mkdir($this->root, 0750, true) && !is_dir($this->root)) {
            throw new RuntimeException('Não foi possível criar o armazenamento de imagens.');
        }
        $realRoot = realpath($this->root);
        if ($realRoot === false) {
            throw new RuntimeException('Não foi possível acessar o armazenamento de imagens.');
        }

        return $realRoot;
    }

    private function isWithinRoot(string $path, string $root): bool
    {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        return str_starts_with(
            strtolower($path),
            strtolower($prefix)
        );
    }

    private function removeTemporaryFiles(string ...$paths): void
    {
        foreach ($paths as $path) {
            if (is_file($path) && !@unlink($path)) {
                error_log('Image processing cleanup failed.');
            }
        }
    }

    private function throwUploadError(int $error): never
    {
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ApiException(413, 'A foto deve ter no máximo 8 MB.', 'image_too_large');
        }
        if (in_array($error, [UPLOAD_ERR_NO_FILE, UPLOAD_ERR_PARTIAL], true)) {
            throw new ApiException(422, 'Selecione uma foto válida.', 'invalid_image');
        }

        throw new RuntimeException('O upload da imagem não pôde ser concluído.');
    }
}
