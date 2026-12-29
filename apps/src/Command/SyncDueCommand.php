<?php

declare(strict_types=1);

namespace App\Command;

use App\Settings\SettingsService;
use App\Widget\SyncWidgetMessage;
use App\Widget\WidgetCacheStore;
use App\Widget\WidgetMetadata;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand(name: 'app:sync-due', description: 'Planifie la synchronisation des widgets actifs')]
final class SyncDueCommand extends Command
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly WidgetCacheStore $cacheStore,
        private readonly MessageBusInterface $bus,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('missing-only', null, InputOption::VALUE_NONE, 'Ne synchroniser que les widgets jamais synchronisés');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $missingOnly = (bool) $input->getOption('missing-only');
        $widgets = $this->settings->getConfig()['widgets'];
        $count = 0;

        foreach (WidgetMetadata::ORDER as $id) {
            if (empty($widgets[$id]['enabled'])) {
                continue;
            }
            if ($missingOnly) {
                $row = $this->cacheStore->find($id);
                if ($row !== null && ($row['status'] ?? 'never_synced') !== 'never_synced') {
                    continue;
                }
            }
            $this->bus->dispatch(new SyncWidgetMessage($id));
            ++$count;
        }

        $output->writeln(sprintf('%d synchronisation(s) dispatchée(s).', $count));

        return Command::SUCCESS;
    }
}
