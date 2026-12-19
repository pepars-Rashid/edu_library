<?php

namespace App\Support;

use App\Exceptions\ApiException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FlutterHelper
{
    public const DEFAULT_LANGUAGE = 'ar';

    /**
     * Read the requested language from Accept-Language (or lang) header.
     */
    public static function language(Request $request): string
    {
        $header = $request->header('Accept-Language') ?? $request->header('lang');

        if (!is_string($header) || trim($header) === '') {
            return self::DEFAULT_LANGUAGE;
        }

        foreach (explode(',', $header) as $part) {
            $code = strtolower(substr(trim(explode(';', $part)[0]), 0, 2));
            if (in_array($code, ['ar', 'en'], true)) {
                return $code;
            }
        }

        return self::DEFAULT_LANGUAGE;
    }

    /**
     * Pick the localized column for a model (e.g. name_ar / name_en).
     */
    public static function localized(Model $model, string $field, string $language): ?string
    {
        $language = in_array($language, ['ar', 'en'], true) ? $language : self::DEFAULT_LANGUAGE;
        $preferred = $field.'_'.$language;
        $fallback = $field.'_'.($language === 'ar' ? 'en' : 'ar');

        $value = $model->getAttribute($preferred);
        if ($value === null || $value === '') {
            $value = $model->getAttribute($fallback);
        }

        return $value;
    }

    /**
     * Get the authenticated user id from the verified JWT (set by middleware).
     */
    public static function userId(Request $request): int
    {
        $userId = $request->attributes->get('auth_user_id');

        if (!$userId) {
            throw new ApiException('Unauthenticated', 401);
        }

        return (int) $userId;
    }

    public static function success(array $data = [], ?string $message = null, int $status = 200): JsonResponse
    {
        $payload = ['success' => true];

        if ($message !== null) {
            $payload['message'] = $message;
        }

        return response()->json(array_merge($payload, $data), $status, [], JSON_UNESCAPED_UNICODE);
    }

    public static function error(string $message, int $status = 400, array $errors = []): JsonResponse
    {
        $payload = ['success' => false, 'message' => $message];

        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status, [], JSON_UNESCAPED_UNICODE);
    }
}
