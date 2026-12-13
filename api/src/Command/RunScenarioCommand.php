<?php

namespace App\Command;

use App\Infrastructure\Scenario\ScenarioRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:scenario:run', description: 'Execute a saved scenario by ID')]
final class RunScenarioCommand extends Command
{
    public function __construct(private readonly ScenarioRunner $runner) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Saved scenario ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->runner->run((string) $input->getArgument('id'));
        $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $result['status'] === 'ok' ? Command::SUCCESS : Command::FAILURE;
    }
}
