<?php

namespace BradTipper\CodeScanner\Cli;

use BradTipper\CodeScanner\Services\ScanRunner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

// CMS 5 autoloads every class while building config, and may not have symfony/console
if (!class_exists(Command::class)) {
    return;
}

/**
 * CMS 6: vendor/bin/sake code-scanner:scan
 *
 * Registered through YAML only when Sake commands exist.
 */
class ScanCommand extends Command
{
    public function __construct()
    {
        parent::__construct('code-scanner:scan');
        $this->setDescription('Check installed packages for security advisories and newer releases');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = ScanRunner::create()->run();
        $output->writeln($result['message'], OutputInterface::OUTPUT_RAW);

        return $result['success'] ? Command::SUCCESS : Command::FAILURE;
    }
}
