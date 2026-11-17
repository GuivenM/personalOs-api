<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Neutral week given to every new account so the app isn't empty on day one.
 * Everything is editable (or replaceable via the schedule import) afterwards.
 */
final class StarterWeek
{
    /** English name => French name. */
    private const FR_NAMES = [
        'Morning routine'   => 'Routine du matin',
        'Focus time'        => 'Temps de concentration',
        'Lunch break'       => 'Pause déjeuner',
        'Learning'          => 'Apprentissage',
        'Exercise'          => 'Sport',
        'Evening wind-down' => 'Fin de soirée',
        'Personal project'  => 'Projet personnel',
        'Rest & people'     => 'Repos et proches',
        'Weekly review'     => 'Bilan de la semaine',
    ];

    /** English description => French description. */
    private const FR_DESCRIPTIONS = [
        'Wake up, move, plan the day'         => 'Réveil, mouvement, planification de la journée',
        'Your most important work'            => 'Ton travail le plus important',
        'Eat, rest, step away'                => 'Manger, se reposer, décrocher',
        'Study or build a skill'              => 'Étudier ou développer une compétence',
        'Move your body'                      => 'Bouger ton corps',
        'Disconnect, read, prepare tomorrow'  => 'Se déconnecter, lire, préparer demain',
        'Start the day slowly'                => 'Commencer la journée doucement',
        'Something you enjoy building'        => 'Quelque chose que tu aimes construire',
        'Family, friends, recharge'           => 'Famille, amis, se ressourcer',
        'Look back, plan the week ahead'      => 'Regarder en arrière, planifier la semaine',
    ];

    /**
     * @param string $lang 'en' (default) or 'fr'
     * @return array<int, array{0:int,1:string,2:string,3:string,4:string}>
     *         [day_of_week (0 = Monday), name, description, time_start, time_end]
     */
    public static function blocks(string $lang = 'en'): array
    {
        $out = [];

        for ($day = 0; $day <= 4; $day++) {
            $out[] = [$day, 'Morning routine',  'Wake up, move, plan the day',      '07:00:00', '08:00:00'];
            $out[] = [$day, 'Focus time',       'Your most important work',         '09:00:00', '12:00:00'];
            $out[] = [$day, 'Lunch break',      'Eat, rest, step away',             '12:00:00', '13:00:00'];
            $out[] = [$day, 'Learning',         'Study or build a skill',           '14:00:00', '15:30:00'];
            $out[] = [$day, 'Exercise',         'Move your body',                   '17:30:00', '18:30:00'];
            $out[] = [$day, 'Evening wind-down', 'Disconnect, read, prepare tomorrow', '21:00:00', '22:00:00'];
        }

        foreach ([5, 6] as $day) {
            $out[] = [$day, 'Morning routine',   'Start the day slowly',            '08:00:00', '09:00:00'];
            $out[] = [$day, 'Personal project',  'Something you enjoy building',    '10:00:00', '12:00:00'];
            $out[] = [$day, 'Rest & people',     'Family, friends, recharge',       '15:00:00', '18:00:00'];
        }
        $out[] = [6, 'Weekly review', 'Look back, plan the week ahead', '19:00:00', '19:30:00'];

        if ($lang === 'fr') {
            foreach ($out as &$b) {
                $b[1] = self::FR_NAMES[$b[1]] ?? $b[1];
                $b[2] = self::FR_DESCRIPTIONS[$b[2]] ?? $b[2];
            }
            unset($b);
        }

        return $out;
    }
}
