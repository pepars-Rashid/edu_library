<?php

namespace App\Support;

use App\Exceptions\ApiException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class Helper
{
    public const DEFAULT_LANGUAGE = 'ar';

    /**
     * Read the requested language from Accept-Language (or lang) header.
     */
    public static function language(Request $request): string
    {
        $header = $request->header('Accept-Language');

        if (! is_string($header) || trim($header) === '') {
            $header = $request->header('lang');
        }

        if (! is_string($header) || trim($header) === '') {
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
     * Get the authenticated user id from Sanctum.
     */
    public static function userId(Request $request): int
    {
        $user = $request->user();

        if (! $user) {
            throw new ApiException('Unauthenticated', 401);
        }

        return (int) $user->id;
    }

    /**
     * Check whether the authenticated user is an admin (live role from database).
     */
    public static function isAdmin(Request $request): bool
    {
        return (bool) ($request->user()?->isAdmin());
    }

    /**
     * Validation rules for a strict Syrian mobile number (e.g. 0912345678).
     */
    public static function phoneRules(bool $unique = false): array
    {
        $rules = [
            'required',
            'string',
            'size:10',
            'regex:/^09[0-9]{8}$/D',
        ];

        if ($unique) {
            $rules[] = Rule::unique('users', 'phone');
        }

        return $rules;
    }

    /**
     * Validation messages for the Syrian phone number rules.
     */
    public static function phoneMessages(): array
    {
        return [
            'phone.required' => 'Phone number is required.',
            'phone.string' => 'Phone number must be a string (e.g., "0912345678").',
            'phone.size' => 'Phone number must be exactly 10 digits.',
            'phone.regex' => 'Phone number must be a valid Syrian number starting with 09 and containing digits only (e.g., 0912345678).',
            'phone.unique' => 'Phone number is already registered.',
        ];
    }

    public static function toCents(float|int|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function fromCents(int $cents): float
    {
        return $cents / 100;
    }

    public static function success(
        array $data = [],
        ?string $message = null,
        int $status = 200,
        ?string $language = null
    ): JsonResponse {
        $payload = [
            'success' => true,
            'status_code' => $status,
        ];

        if ($message !== null) {
            $payload['message'] = $message;
        }

        unset($data['success'], $data['message'], $data['status_code'], $data['language']);

        $response = response()->json(
            array_merge($payload, $data),
            $status,
            [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return self::withLanguage($response, $language ?? self::DEFAULT_LANGUAGE);
    }

    public static function error(
        string $message,
        int $status = 400,
        array $errors = [],
        ?string $language = null
    ): JsonResponse {
        $payload = [
            'success' => false,
            'status_code' => $status,
            'message' => $message,
        ];

        if (! empty($errors)) {
            $payload['errors'] = $errors;
        }

        $response = response()->json($payload, $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return self::withLanguage($response, $language ?? self::DEFAULT_LANGUAGE);
    }

    public static function withLanguage(JsonResponse $response, string $language): JsonResponse
    {
        $language = in_array($language, ['ar', 'en'], true) ? $language : self::DEFAULT_LANGUAGE;

        return $response->header('Content-Language', $language)
            ->header('X-App-Language', $language);
    }
}
