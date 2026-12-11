<?php
declare(strict_types=1);

namespace PaceMate\Services;

use PaceMate\Core\AppException;
use PaceMate\Domain\Catalog;
use PaceMate\Domain\Pace;
use PaceMate\Repositories\ProfileRepository;

/** The runner's preferences that drive the Pace fit indicator. */
final class ProfileService
{
    public const DEFAULT = ['paceSec' => 360, 'level' => 'intermediate', 'preferredKm' => 8.0];

    public function __construct(private readonly ProfileRepository $profiles) {}

    /** @return array{paceSec:int,level:string,preferredKm:float,isDefault:bool} */
    public function get(int $userId): array
    {
        $row = $this->profiles->find($userId);
        if ($row === null) {
            return self::DEFAULT + ['isDefault' => true];
        }
        return [
            'paceSec' => (int)$row['pace_sec_per_km'], 'level' => (string)$row['level'],
            'preferredKm' => (float)$row['preferred_km'], 'isDefault' => false,
        ];
    }

    /** @param array<string,mixed> $in @return array{paceSec:int,level:string,preferredKm:float,isDefault:bool} */
    public function save(int $userId, array $in): array
    {
        $errors = [];
        $pace = Pace::parse($in['paceSec'] ?? null);
        if ($pace === null) {
            $errors['paceSec'] = 'Pace must be between 2:00 and 15:00 per km.';
        }
        $level = (string)($in['level'] ?? '');
        if (!in_array($level, Catalog::LEVELS, true)) {
            $errors['level'] = 'Choose a level.';
        }
        $km = $in['preferredKm'] ?? null;
        if (!is_numeric($km) || (float)$km < 1 || (float)$km > 100) {
            $errors['preferredKm'] = 'Preferred distance must be between 1 and 100 km.';
        }
        if ($errors) {
            throw AppException::validation($errors);
        }
        $this->profiles->save($userId, $pace, $level, round((float)$km, 1));
        return $this->get($userId);
    }
}
