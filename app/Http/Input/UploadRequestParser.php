<?php

declare(strict_types=1);

namespace App\Http\Input;

use App\Domain\Category;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\PayloadTooLargeException;
use App\Domain\Exception\StorageException;
use App\Domain\Exception\UnsupportedMediaTypeException;
use App\Domain\Visibility;
use App\Services\UploadCommand;

final class UploadRequestParser
{
    /** @var callable(string): bool */
    private $isUploadedFile;

    public function __construct(?callable $isUploadedFile = null)
    {
        $this->isUploadedFile = $isUploadedFile ?? static fn (string $path): bool => is_uploaded_file($path);
    }

    public function parse(array $post, array $files, int $contentLength, int $postMaxBytes, int $maxUploadBytes): UploadCommand
    {
        if ($contentLength > $postMaxBytes) {
            throw new PayloadTooLargeException('Payload too large');
        }

        $errors = [];
        $tenantId = isset($post['tenant_id']) && is_string($post['tenant_id']) ? trim($post['tenant_id']) : '';
        if ($tenantId === '') {
            $errors['tenant_id'] = 'tenant_id is required';
        } elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $tenantId) || str_contains($tenantId, '..')) {
            $errors['tenant_id'] = 'tenant_id is invalid';
        }

        $categoryValue = isset($post['category']) && is_string($post['category']) ? trim($post['category']) : '';
        $category = null;
        if ($categoryValue === '') {
            $errors['category'] = 'category is required';
        } else {
            try { $category = Category::fromInput($categoryValue); }
            catch (InvalidInputException) { $errors['category'] = 'Category must be one of: image, document, invoice, other'; }
        }

        $visibilityValue = isset($post['visibility']) && is_string($post['visibility']) ? trim($post['visibility']) : '';
        $visibility = null;
        if ($visibilityValue === '') {
            $errors['visibility'] = 'visibility is required';
        } else {
            try { $visibility = Visibility::fromInput($visibilityValue); }
            catch (InvalidInputException) { $errors['visibility'] = 'Visibility must be one of: public, tenant_private, user_private'; }
        }

        $tenantIdentifier = $this->optionalString($post, 'tenant_identifier', 128, 'tenant_identifier', $errors);
        $title = $this->optionalString($post, 'title', 255, 'title', $errors);
        $createdBy = $this->optionalString($post, 'created_by_user_id', 128, 'created_by_user_id', $errors);

        $generateThumbnails = false;
        if (array_key_exists('generate_thumbnails', $post)) {
            $raw = is_string($post['generate_thumbnails']) ? $post['generate_thumbnails'] : null;
            try {
                $generateThumbnails = BoolParser::parse($raw, false);
            } catch (InvalidInputException) {
                $errors['generate_thumbnails'] = 'generate_thumbnails must be exactly "true" or "false"';
            }
        }

        $file = $files['file'] ?? null;
        $tmpPath = '';
        $clientFilename = '';
        $sizeBytes = 0;
        if ($file === null) {
            $errors['file'] = 'file is required';
        } elseif (!is_array($file)) {
            $errors['file'] = 'file must be a single upload';
        } elseif (is_array($file['name'] ?? null) || is_array($file['tmp_name'] ?? null) || is_array($file['error'] ?? null)) {
            $errors['file'] = 'Multiple files are not allowed';
        } else {
            $error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_OK;
            if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
                throw new PayloadTooLargeException('Payload too large');
            }
            if ($error === UPLOAD_ERR_NO_FILE || $error === UPLOAD_ERR_PARTIAL) {
                $errors['file'] = 'file upload is missing or incomplete';
            } elseif ($error === UPLOAD_ERR_NO_TMP_DIR || $error === UPLOAD_ERR_CANT_WRITE) {
                throw new StorageException('Could not store uploaded file');
            } elseif ($error !== UPLOAD_ERR_OK) {
                $errors['file'] = 'file upload failed';
            } else {
                $tmpPath = is_string($file['tmp_name'] ?? null) ? (string) $file['tmp_name'] : '';
                $clientFilename = is_string($file['name'] ?? null) ? trim((string) $file['name']) : '';
                $sizeBytes = isset($file['size']) ? (int) $file['size'] : 0;
                if ($tmpPath === '' || !($this->isUploadedFile)($tmpPath)) {
                    $errors['file'] = 'file is not a valid uploaded file';
                }
            }
        }

        if ($sizeBytes > $maxUploadBytes) {
            throw new PayloadTooLargeException('Upload exceeds the maximum allowed size');
        }
        if ($errors !== []) {
            throw new InvalidInputException('Invalid input', 400, null, $errors);
        }

        return new UploadCommand($tenantId, $tenantIdentifier, $category, $visibility, $title, $createdBy, $generateThumbnails, $tmpPath, $clientFilename, $sizeBytes);
    }

    private function optionalString(array $post, string $key, int $max, string $field, array &$errors): ?string
    {
        if (!array_key_exists($key, $post)) {
            return null;
        }
        if (!is_string($post[$key])) {
            $errors[$field] = $field . ' must be a string';
            return null;
        }
        $value = trim($post[$key]);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            $errors[$field] = $field . ' exceeds ' . $max . ' characters';
            return null;
        }
        return $value;
    }
}
