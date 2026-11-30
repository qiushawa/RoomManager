<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * 列表篩選用的查詢字串讀取：只接受純量值。
 * 網址被改成陣列（例如 ?status[]=x）時視為未填，避免字串轉型或比對時拋出例外（HTTP 500）。
 */
class FilterInput
{
    public static function string(Request $request, string $key, string $default = ''): string
    {
        $value = $request->input($key);

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    /**
     * 只在有帶參數時回傳字串；未帶或不是純量則回傳 null。
     */
    public static function nullableString(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return $request->has($key) && is_scalar($value) ? trim((string) $value) : null;
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    public static function only(Request $request, array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            if ($request->has($key)) {
                $result[$key] = self::string($request, $key);
            }
        }

        return $result;
    }
}
