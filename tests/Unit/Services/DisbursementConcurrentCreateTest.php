<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Dtos\CreateDisbursementRecordDto;
use App\Dtos\CreateDisbursementSessionDto;
use App\Repositories\DisbursementRecordRepository;
use App\Repositories\DisbursementSessionRepository;
use App\Services\DisbursementService;
use PDOException;
use PHPUnit\Framework\TestCase;

final class DisbursementConcurrentCreateTest extends TestCase
{
    public function testRecordRaceReturnsTheRowCreatedByTheOtherRequest(): void
    {
        $sessions = $this->createMock(DisbursementSessionRepository::class);
        $sessions->method('findById')->willReturn(['id' => 7, 'organization_id' => 3, 'fiscal_year' => 2569]);
        $sessions->method('activitiesForSession')->willReturn([['activity_id' => 31]]);
        $records = $this->createMock(DisbursementRecordRepository::class);
        $records->method('findBySessionAndActivity')->willReturnOnConsecutiveCalls(
            null,
            ['id' => 42, 'session_id' => 7, 'activity_id' => 31, 'status' => 'draft'],
        );
        $conflict = new PDOException('duplicate key');
        $conflict->errorInfo = ['23000', 1062, 'Duplicate entry'];
        $records->method('insert')->willThrowException($conflict);

        $service = new DisbursementService($sessions, $records);

        $result = $service->createOrFetchRecord(
            'admin',
            ['id' => 1, 'role' => 'admin'],
            new CreateDisbursementRecordDto(7, 31),
        );

        $this->assertSame(42, $result['id']);
        $this->assertSame(31, $result['activity_id']);
    }

    public function testSessionRaceReturnsTheRowCreatedByTheOtherRequest(): void
    {
        $sessions = $this->createMock(DisbursementSessionRepository::class);
        $sessions->method('findByOrgYearMonth')->willReturnOnConsecutiveCalls(
            null,
            ['id' => 88, 'organization_id' => 3, 'fiscal_year' => 2569, 'record_month' => 10, 'record_date' => '2026-01-01', 'created_by' => 1],
        );
        $sessions->method('findById')->willReturn([
            'id' => 88, 'organization_id' => 3, 'fiscal_year' => 2569,
            'record_month' => 10, 'record_date' => '2026-01-01', 'created_by' => 1,
        ]);
        $conflict = new PDOException('duplicate key');
        $conflict->errorInfo = ['23000', 1062, 'Duplicate entry'];
        $sessions->method('insert')->willThrowException($conflict);

        $service = new DisbursementService($sessions);

        $result = $service->createOrFetchSession(
            'admin',
            ['id' => 1, 'role' => 'admin'],
            new CreateDisbursementSessionDto(3, 2569, 10, '2026-01-01'),
        );

        $this->assertSame(88, $result['id']);
    }

    public function testRecordNonUniqueErrorStillPropagates(): void
    {
        $sessions = $this->createMock(DisbursementSessionRepository::class);
        $sessions->method('findById')->willReturn(['id' => 7, 'organization_id' => 3, 'fiscal_year' => 2569]);
        $sessions->method('activitiesForSession')->willReturn([['activity_id' => 31]]);
        $records = $this->createMock(DisbursementRecordRepository::class);
        $records->method('findBySessionAndActivity')->willReturn(null);
        $error = new PDOException('connection lost');
        $error->errorInfo = ['08000', 0, 'connection lost'];
        $records->method('insert')->willThrowException($error);

        $service = new DisbursementService($sessions, $records);

        $this->expectException(PDOException::class);
        $service->createOrFetchRecord(
            'admin',
            ['id' => 1, 'role' => 'admin'],
            new CreateDisbursementRecordDto(7, 31),
        );
    }
}
