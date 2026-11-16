<?php
declare(strict_types=1);

namespace Helpers;

/**
 * Neutral week given to every new account so the app isn't empty on day one.
 * Everything is editable (or replaceable via the schedule import) afterwards.
 */
final class StarterWeek
{
    /**
     * @return array<int, array{0:int,1:string,2:string,3:string,4:string}>
     *         [day_of_week (0 = Monday), name, description, time_start, time_end]
     */
    public static function blocks(): array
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

        return $out;
    }
}
