<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Thai provenance line for report exports: names the data source and, for
 * cumulative snapshots, the close-of-period date. Mirrors the SPA badge
 * text so a downloaded file states the same provenance as the screen.
 */
final class ExportProvenance
{
    public const SOURCE_LABELS = [
        'snapshot' => 'ข้อมูลสะสมจาก snapshot',
        'tracking' => 'ข้อมูลจากบันทึกการเบิกจ่ายรายเดือน',
        'none' => 'ยังไม่มีผลเบิกจ่ายสะสม',
    ];

    public static function line(string $dataSource, ?string $asOfDate): string
    {
        $label = self::SOURCE_LABELS[$dataSource] ?? self::SOURCE_LABELS['none'];
        if ($dataSource === 'snapshot' && $asOfDate !== null && $asOfDate !== '') {
            return "แหล่งข้อมูล: {$label} ณ วันที่ " . DateHelper::thaiDateShort($asOfDate);
        }

        return "แหล่งข้อมูล: {$label}";
    }
}
