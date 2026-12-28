<?php

declare(strict_types=1);

namespace App\Dtos;

/**
 * Shared parser for optional multi-org (?org_ids=19,8,49) and legacy single-org
 * (?org_id=19) query parameters. Keeps validation consistent across dashboard
 * and quarterly plan read endpoints.
 */
final class OrgIdsParser
{
    private const INVALID_MESSAGE = 'รหัสหน่วยงานไม่ถูกต้อง';

    /**
     * @return array{ok:bool, ids:?list<int>, error:?string, field:?string}
     */
    public static function parse(?string $orgIdsRaw, ?string $orgIdRaw): array
    {
        $multi = $orgIdsRaw === null ? '' : trim($orgIdsRaw);
        if ($multi !== '') {
            $ids = [];
            foreach (explode(',', $multi) as $part) {
                $token = trim($part);
                if ($token === '' || !ctype_digit($token) || (int) $token <= 0) {
                    return [
                        'ok' => false,
                        'ids' => null,
                        'error' => self::INVALID_MESSAGE,
                        'field' => 'org_ids',
                    ];
                }
                $ids[] = (int) $token;
            }

            return [
                'ok' => true,
                'ids' => array_values(array_unique($ids)),
                'error' => null,
                'field' => null,
            ];
        }

        $single = $orgIdRaw === null ? '' : trim($orgIdRaw);
        if ($single !== '') {
            if (!ctype_digit($single) || (int) $single <= 0) {
                return [
                    'ok' => false,
                    'ids' => null,
                    'error' => self::INVALID_MESSAGE,
                    'field' => 'org_id',
                ];
            }

            return [
                'ok' => true,
                'ids' => [(int) $single],
                'error' => null,
                'field' => null,
            ];
        }

        return [
            'ok' => true,
            'ids' => null,
            'error' => null,
            'field' => null,
        ];
    }
}
