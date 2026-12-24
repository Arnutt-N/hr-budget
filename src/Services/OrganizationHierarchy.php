<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Where each org_type may sit: กระทรวง → กรม → สำนัก/กอง → up to two sub-unit
 * levels. `province` (สำนักงานยุติธรรมจังหวัด) ranks with สำนัก/กอง.
 */
final class OrganizationHierarchy
{
    /** กระทรวง 0, กรม 1, สำนัก/กอง 2, sub-units 3 and 4. */
    public const MAX_LEVEL = 4;

    private const TIER_MINISTRY = 0;
    private const TIER_DEPARTMENT = 1;
    private const TIER_DIVISION = 2;
    private const TIER_SUB_UNIT = 3;

    private const TIERS = [
        'ministry' => self::TIER_MINISTRY,
        'department' => self::TIER_DEPARTMENT,
        'division' => self::TIER_DIVISION,
        'province' => self::TIER_DIVISION,
        'section' => self::TIER_SUB_UNIT,
        'office' => self::TIER_SUB_UNIT,
    ];

    public static function tier(?string $orgType): ?int
    {
        return self::TIERS[$orgType ?? ''] ?? null;
    }

    /** True for สำนัก/กอง and sub-units. Whether ministry and department cascade is still the owner's call. */
    public static function closesSubUnits(?string $orgType): bool
    {
        return (self::tier($orgType) ?? self::TIER_MINISTRY) >= self::TIER_DIVISION;
    }

    /**
     * @param array<string,mixed>|null $parent organizations row, null for the root
     * @throws OrganizationRuleException when the type may not sit under $parent
     */
    public static function assertPlacement(?string $orgType, ?array $parent): void
    {
        $parentTier = self::tier($parent['org_type'] ?? null);

        $error = match (self::tier($orgType)) {
            null => 'กรุณาระบุประเภทหน่วยงาน',
            self::TIER_MINISTRY => $parent === null ? null : 'กระทรวงต้องไม่มีต้นสังกัด',
            self::TIER_DEPARTMENT => $parentTier === self::TIER_MINISTRY ? null : 'กรมต้องอยู่ภายใต้กระทรวง',
            self::TIER_DIVISION => $parentTier === self::TIER_DEPARTMENT ? null : 'สำนัก/กองต้องอยู่ภายใต้กรม',
            default => $parentTier === self::TIER_DIVISION || $parentTier === self::TIER_SUB_UNIT
                ? null
                : 'หน่วยงานย่อยต้องอยู่ภายใต้สำนัก/กอง',
        };
        if ($error !== null) {
            throw new OrganizationRuleException($error);
        }
        if (self::levelUnder($parent) > self::MAX_LEVEL) {
            throw new OrganizationRuleException('หน่วยงานย่อยต่ำกว่าสำนัก/กองมีได้ไม่เกิน 2 ระดับ');
        }
    }

    /** @param array<string,mixed>|null $parent */
    public static function levelUnder(?array $parent): int
    {
        return $parent === null ? 0 : (int) $parent['level'] + 1;
    }
}
