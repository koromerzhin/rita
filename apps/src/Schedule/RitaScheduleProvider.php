<?php

declare(strict_types=1);

namespace App\Schedule;

use App\Settings\SettingsService;
use App\Widget\SyncWidgetMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule('rita')]
final class RitaScheduleProvider implements ScheduleProviderInterface
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    public function getSchedule(): Schedule
    {
        $schedule = new Schedule();
        foreach ($this->settings->getConfig()['widgets'] as $id => $w) {
            if (!empty($w['enabled'])) {
                $interval = (int) $w['intervalSeconds'];
                $schedule->add(RecurringMessage::every("{$interval} seconds", new SyncWidgetMessage((string) $id)));
            }
        }

        return $schedule;
    }
}
