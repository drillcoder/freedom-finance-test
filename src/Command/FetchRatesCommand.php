<?php

declare(strict_types=1);

namespace App\Command;

use App\Message\FetchRatesMessage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand(
    name: 'app:fetch-rates',
    description: 'Dispatch messages to fetch currency rates from CBR for the specified number of days'
)]
class FetchRatesCommand extends Command
{
    public function __construct(
        private readonly MessageBusInterface $messageBus
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'days',
                'd',
                InputOption::VALUE_REQUIRED,
                'Number of days to fetch rates for (counting back from today)',
                '180'
            )
            ->addOption(
                'start-date',
                's',
                InputOption::VALUE_REQUIRED,
                'Start date (format: Y-m-d). If not provided, uses today minus days'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = (int)$input->getOption('days');
        $startDateStr = $input->getOption('start-date');

        if ($startDateStr) {
            $startDate = new \DateTime($startDateStr);
        } else {
            $startDate = new \DateTime('today');
        }

        $io->title('Currency Rates Fetcher');
        $io->info("Dispatching {$days} messages to fetch rates from {$startDate->format('Y-m-d')}" .
            " going back {$days} days");

        $dispatchedCount = 0;

        for ($i = 0; $i < $days; $i++) {
            $date = (clone $startDate)->modify("-{$i} days");
            $message = new FetchRatesMessage($date->format('Y-m-d'));

            $this->messageBus->dispatch($message);
            $dispatchedCount++;

            if ($output->isVerbose()) {
                $io->writeln("Dispatched message for date: {$date->format('Y-m-d')}");
            }
        }

        $io->success("Successfully dispatched {$dispatchedCount} messages to the queue.");

        $io->note('Start the worker with: php bin/console messenger:consume async -vv');

        return Command::SUCCESS;
    }
}
