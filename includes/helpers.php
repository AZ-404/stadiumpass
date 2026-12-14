<?php
/**
 * Shared domain & presentation helpers for Stadium Pass.
 */

if (!function_exists('team_logo_path')) {
    function team_logo_path(?string $logo, string $root_path = ''): string {
        $file = trim((string)$logo);
        if ($file === '') {
            $file = 'default.svg';
        }
        $diskPath = dirname(__DIR__) . '/assets/images/teams/' . basename($file);
        if (!is_file($diskPath)) {
            $file = 'default.svg';
        }
        return $root_path . 'assets/images/teams/' . rawurlencode(basename($file));
    }
}

if (!function_exists('format_egp')) {
    function format_egp(float $amount): string {
        return 'EGP ' . number_format($amount, 2);
    }
}

if (!function_exists('compute_league_standings')) {
    /**
     * Computes Egyptian Premier League standings from teams and finished matches.
     *
     * @param array<int, array<string, mixed>> $teams
     * @param array<int, array<string, mixed>> $matches
     * @return array<int, array<string, mixed>>
     */
    function compute_league_standings(array $teams, array $matches): array {
        $standings = [];
        foreach ($teams as $t) {
            $id = (int)$t['id'];
            $standings[$id] = [
                'id'    => $id,
                'name'  => $t['name'],
                'short' => $t['short_name'] ?? strtoupper(substr($t['name'], 0, 3)),
                'logo'  => $t['logo'] ?? 'default.svg',
                'p'     => 0,
                'w'     => 0,
                'd'     => 0,
                'l'     => 0,
                'gf'    => 0,
                'ga'    => 0,
                'gd'    => 0,
                'pts'   => 0,
                'form'  => [],
            ];
        }

        // Process chronologically so form array ends with most recent match
        usort($matches, fn($a, $b) => strcmp(($a['match_date'] ?? '') . ' ' . ($a['match_time'] ?? ''), ($b['match_date'] ?? '') . ' ' . ($b['match_time'] ?? '')));

        foreach ($matches as $m) {
            if (($m['status'] ?? '') !== 'finished' || $m['home_score'] === null || $m['away_score'] === null) {
                continue;
            }
            $hId = (int)$m['home_team_id'];
            $aId = (int)$m['away_team_id'];
            $hs  = (int)$m['home_score'];
            $as  = (int)$m['away_score'];

            if (isset($standings[$hId])) {
                $standings[$hId]['p']++;
                $standings[$hId]['gf'] += $hs;
                $standings[$hId]['ga'] += $as;
                if ($hs > $as) {
                    $standings[$hId]['w']++;
                    $standings[$hId]['pts'] += 3;
                    $standings[$hId]['form'][] = 'W';
                } elseif ($hs === $as) {
                    $standings[$hId]['d']++;
                    $standings[$hId]['pts'] += 1;
                    $standings[$hId]['form'][] = 'D';
                } else {
                    $standings[$hId]['l']++;
                    $standings[$hId]['form'][] = 'L';
                }
            }

            if (isset($standings[$aId])) {
                $standings[$aId]['p']++;
                $standings[$aId]['gf'] += $as;
                $standings[$aId]['ga'] += $hs;
                if ($as > $hs) {
                    $standings[$aId]['w']++;
                    $standings[$aId]['pts'] += 3;
                    $standings[$aId]['form'][] = 'W';
                } elseif ($as === $hs) {
                    $standings[$aId]['d']++;
                    $standings[$aId]['pts'] += 1;
                    $standings[$aId]['form'][] = 'D';
                } else {
                    $standings[$aId]['l']++;
                    $standings[$aId]['form'][] = 'L';
                }
            }
        }

        foreach ($standings as &$row) {
            $row['gd'] = $row['gf'] - $row['ga'];
            $row['form'] = array_slice($row['form'], -5);
        }
        unset($row);

        $list = array_values($standings);
        usort($list, function ($a, $b) {
            if ($b['pts'] !== $a['pts']) return $b['pts'] - $a['pts'];
            if ($b['gd'] !== $a['gd']) return $b['gd'] - $a['gd'];
            if ($b['gf'] !== $a['gf']) return $b['gf'] - $a['gf'];
            return strcmp($a['name'], $b['name']);
        });

        return $list;
    }
}

if (!function_exists('can_cancel_booking')) {
    function can_cancel_booking(array $booking, int $usedTicketsCount, ?int $now = null): bool {
        $now = $now ?? time();
        if (($booking['status'] ?? '') !== 'confirmed') {
            return false;
        }
        if (($booking['match_status'] ?? '') !== 'upcoming') {
            return false;
        }
        $kickoff = strtotime(($booking['match_date'] ?? '') . ' ' . ($booking['match_time'] ?? ''));
        if ($kickoff === false || $kickoff <= $now) {
            return false;
        }
        return $usedTicketsCount === 0;
    }
}
