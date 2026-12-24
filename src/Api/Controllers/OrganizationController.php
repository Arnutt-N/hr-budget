<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\CreateOrganizationDto;
use App\Dtos\UpdateOrganizationDto;
use App\Services\OrganizationRuleException;
use App\Services\OrganizationService;

final class OrganizationController
{
    public function __construct(
        private readonly OrganizationService $service = new OrganizationService()
    ) {}

    public function list(bool $exit = true): void
    {
        $user = AuthMiddleware::require();

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 100)));
        $orgTypes = $this->orgTypeFilter();
        if ($orgTypes === null) {
            ApiResponse::validationFailed(['org_types' => 'ประเภทหน่วยงานไม่ถูกต้อง'], 'Validation failed', $exit);
            return;
        }
        $result = ($user['role'] ?? '') === 'admin'
            ? $this->service->list($page, $perPage, $orgTypes)
            : $this->service->listForActor($user, $page, $perPage, $orgTypes);

        ApiResponse::ok($result['data'], $result['meta'], $exit);
    }

    /**
     * Optional `?org_types=ministry,department` filter; null means an unknown type.
     *
     * @return list<string>|null
     */
    private function orgTypeFilter(): ?array
    {
        $raw = $_GET['org_types'] ?? null;
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $types = array_values(array_unique(array_map('trim', explode(',', $raw))));
        foreach ($types as $type) {
            if (!in_array($type, CreateOrganizationDto::ORG_TYPES, true)) {
                return null;
            }
        }

        return $types;
    }

    public function create(): void
    {
        $user = AuthMiddleware::require();
        if (($user['role'] ?? '') !== 'admin') {
            ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง');
            return;
        }

        try {
            $dto = CreateOrganizationDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $id = $this->service->create($user['role'] ?? 'viewer', $dto);
            if ($id === null) {
                ApiResponse::error('ไม่สามารถสร้างหน่วยงานได้ อาจมีรหัสนี้อยู่แล้ว', 422);
            }

            $item = $this->service->findById($id);
            ApiResponse::created($item);
        } catch (OrganizationRuleException $e) {
            ApiResponse::error($e->getMessage(), 422);
        } catch (\Throwable $e) {
            error_log("[OrganizationController::create] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function show(string $id): void
    {
        $user = AuthMiddleware::require();

        if (($user['role'] ?? '') !== 'admin') {
            ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง');
            return;
        }

        $item = $this->service->findById((int) $id);
        if ($item === null) {
            ApiResponse::notFound('ไม่พบหน่วยงาน');
            return;
        }

        ApiResponse::ok($item);
    }

    public function update(string $id): void
    {
        $user = AuthMiddleware::require();
        if (($user['role'] ?? '') !== 'admin') {
            ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง');
            return;
        }

        try {
            $dto = UpdateOrganizationDto::fromRequest();
            $errors = $dto->validate();
            if (!empty($errors)) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $result = $this->service->update($user['role'] ?? 'viewer', (int) $id, $dto);
            if ($result === null) {
                ApiResponse::notFound('ไม่พบหน่วยงาน');
                return;
            }
            if ($result === false) {
                ApiResponse::error('ไม่สามารถแก้ไขหน่วยงานได้', 422);
            }
            ApiResponse::ok($this->service->findById((int) $id));
        } catch (OrganizationRuleException $e) {
            ApiResponse::error($e->getMessage(), 422);
        } catch (\PDOException $e) {
            error_log("[OrganizationController::update] {$e->getMessage()}");
            ApiResponse::error('ไม่สามารถแก้ไขหน่วยงานได้ เนื่องจากมีข้อมูลที่เกี่ยวข้องอยู่', 409);
        } catch (\Throwable $e) {
            error_log("[OrganizationController::update] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }

    public function delete(string $id): void
    {
        $user = AuthMiddleware::require();
        if (($user['role'] ?? '') !== 'admin') {
            ApiResponse::forbidden('ไม่มีสิทธิ์เข้าถึง');
            return;
        }

        try {
            $result = $this->service->delete($user['role'] ?? 'viewer', (int) $id);
            if ($result === null) {
                ApiResponse::notFound('ไม่พบหน่วยงาน');
                return;
            }
            ApiResponse::noContent();
        } catch (OrganizationRuleException $e) {
            ApiResponse::error($e->getMessage(), 409);
        } catch (\PDOException $e) {
            error_log("[OrganizationController::delete] {$e->getMessage()}");
            ApiResponse::error('ไม่สามารถลบหน่วยงานได้ เนื่องจากมีข้อมูลที่เกี่ยวข้องอยู่', 409);
        } catch (\Throwable $e) {
            error_log("[OrganizationController::delete] {$e->getMessage()}");
            ApiResponse::error('เกิดข้อผิดพลาดในระบบ', 500);
        }
    }
}
