<?php
namespace App\Command;
use App\Infrastructure\Netatmo\ClimateHistory;
use App\Infrastructure\Netatmo\NetatmoClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'app:climate:collect')]
final class CollectClimateCommand extends Command
{
    public function __construct(private readonly NetatmoClient $client,private readonly ClimateHistory $history) { parent::__construct(); }
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        if (!$this->client->isConfigured()) return Command::SUCCESS;
        try { $this->history->collect($this->client->stations()); }
        catch (\Throwable) { $output->writeln('Climate collection unavailable.'); return Command::FAILURE; }
        return Command::SUCCESS;
    }
}
