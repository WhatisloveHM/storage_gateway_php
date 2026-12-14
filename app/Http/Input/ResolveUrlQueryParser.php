<?php

declare(strict_types=1);

namespace App\Http\Input;

use App\Domain\Disposition;
use App\Domain\Exception\InvalidInputException;
use App\Services\ResolveUrlQuery;

final class ResolveUrlQueryParser
{
    public function parse(string $id, array $query, Disposition $defaultDisposition): ResolveUrlQuery
    {
        $errors = [];
        $width = $this->optionalDigit($query, 'width', $errors);
        $height = $this->optionalDigit($query, 'height', $errors);
        $expiresIn = $this->optionalDigit($query, 'expires_in', $errors);

        $variant = isset($query['variant']) && is_string($query['variant']) ? trim($query['variant']) : null;
        if ($variant === '') $variant = null;

        $fit = isset($query['fit']) && is_string($query['fit']) ? trim($query['fit']) : null;
        if ($fit === '') $fit = null;
        $format = isset($query['format']) && is_string($query['format']) ? trim($query['format']) : null;
        if ($format === '') $format = null;

        $disposition = $defaultDisposition;
        if (array_key_exists('disposition', $query)) {
            $raw = is_string($query['disposition']) ? trim($query['disposition']) : '';
            try { $disposition = Disposition::fromInput($raw); }
            catch (InvalidInputException) { $errors['disposition'] = 'Disposition must be one of: inline, attachment'; }
        }

        $forcePresign = false;
        if (array_key_exists('force_presign', $query)) {
            $raw = is_string($query['force_presign']) ? $query['force_presign'] : null;
            try { $forcePresign = BoolParser::parse($raw, false); }
            catch (InvalidInputException) { $errors['force_presign'] = 'force_presign must be exactly "true" or "false"'; }
        }

        if ($errors !== []) throw new InvalidInputException('Invalid input', 400, null, $errors);
        return new ResolveUrlQuery($id, $variant, $width, $height, $fit, $format, $disposition, $expiresIn, $forcePresign);
    }

    private function optionalDigit(array $query, string $key, array &$errors): ?int
    {
        if (!array_key_exists($key, $query)) return null;
        $value = is_string($query[$key]) ? $query[$key] : '';
        if ($value === '' || !ctype_digit($value)) {
            $errors[$key] = $key . ' must contain digits only';
            return null;
        }
        return (int) $value;
    }
}
