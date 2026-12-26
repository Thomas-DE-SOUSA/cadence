<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure\Source;

/** Sync zones (region codes, as DATAtourisme names them) and their departments. */
final class SyncZones
{
    private const DEPARTMENTS = [
        'ara' => ['01', '03', '07', '15', '26', '38', '42', '43', '63', '69', '73', '74'],
        'bfc' => ['21', '25', '39', '58', '70', '71', '89', '90'],
        'bre' => ['22', '29', '35', '56'],
        'cvl' => ['18', '28', '36', '37', '41', '45'],
        'cor' => ['2A', '2B'],
        'gde' => ['08', '10', '51', '52', '54', '55', '57', '67', '68', '88'],
        'hdf' => ['02', '59', '60', '62', '80'],
        'idf' => ['75', '77', '78', '91', '92', '93', '94', '95'],
        'nor' => ['14', '27', '50', '61', '76'],
        'naq' => ['16', '17', '19', '23', '24', '33', '40', '47', '64', '79', '86', '87'],
        'occ' => ['09', '11', '12', '30', '31', '32', '34', '46', '48', '65', '66', '81', '82'],
        'pdl' => ['44', '49', '53', '72', '85'],
        'pac' => ['04', '05', '06', '13', '83', '84'],
    ];

    /** @return list<string> */
    public static function departments(string $zone): array
    {
        return self::DEPARTMENTS[$zone] ?? throw new \InvalidArgumentException("Unknown sync zone \"{$zone}\".");
    }

    /**
     * @param list<string> $zones
     *
     * @return list<string>
     */
    public static function departmentsOf(array $zones): array
    {
        return array_values(array_unique(array_merge(...array_map(self::departments(...), $zones))));
    }
}
