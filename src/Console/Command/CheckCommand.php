<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Console\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use MeetMage\UpgradeReadiness\Model\Report;
use MeetMage\UpgradeReadiness\Model\Scanner;
use MeetMage\UpgradeReadiness\Model\Status;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento meetmage:upgrade:check [--target=2.4.9-p1] [--php=8.4] [--all] [--format=json] [--fail-on-blockers]
 */
class CheckCommand extends Command
{
    private const OPTION_TARGET = 'target';
    private const OPTION_PHP = 'php';
    private const OPTION_ALL = 'all';
    private const OPTION_FORMAT = 'format';
    private const OPTION_FAIL = 'fail-on-blockers';
    private const OPTION_LIST = 'list-targets';

    /**
     * @var Scanner
     */
    private Scanner $scanner;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * @param Scanner $scanner
     * @param Json $json
     * @param string|null $name
     */
    public function __construct(Scanner $scanner, Json $json, ?string $name = null)
    {
        $this->scanner = $scanner;
        $this->json = $json;
        parent::__construct($name);
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('meetmage:upgrade:check')
            ->setDescription('Check every extension and app/code module against a target Magento and PHP version')
            ->addOption(
                self::OPTION_TARGET,
                null,
                InputOption::VALUE_REQUIRED,
                'Target Magento version, e.g. 2.4.9-p1 (default: newest release)'
            )
            ->addOption(
                self::OPTION_PHP,
                null,
                InputOption::VALUE_REQUIRED,
                'Target PHP version, e.g. 8.4 (default: newest the target supports)'
            )
            ->addOption(self::OPTION_ALL, null, InputOption::VALUE_NONE, 'Also list extensions that are ready')
            ->addOption(self::OPTION_FORMAT, null, InputOption::VALUE_REQUIRED, 'table or json', 'table')
            ->addOption(
                self::OPTION_FAIL,
                null,
                InputOption::VALUE_NONE,
                'Exit with code 1 when an extension blocks the upgrade'
            )
            ->addOption(self::OPTION_LIST, null, InputOption::VALUE_NONE, 'List the upgrade targets and exit');
        parent::configure();
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if ($input->getOption(self::OPTION_LIST)) {
                foreach ($this->scanner->getTargetOptions() as $version => $php) {
                    $output->writeln(sprintf('%s  (PHP %s)', $version, implode(', ', $php)));
                }
                return Command::SUCCESS;
            }
            $report = $this->scanner->scan(
                (string) $input->getOption(self::OPTION_TARGET),
                (string) $input->getOption(self::OPTION_PHP)
            );
        } catch (LocalizedException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        if ($input->getOption(self::OPTION_FORMAT) === 'json') {
            $output->writeln($this->json->serialize($report->toArray()));
        } else {
            $this->renderTable($report, (bool) $input->getOption(self::OPTION_ALL), $output);
        }

        if ($input->getOption(self::OPTION_FAIL) && $report->getVerdict() === Report::VERDICT_BLOCKED) {
            return Command::FAILURE;
        }
        return Command::SUCCESS;
    }

    /**
     * Print the report as a table.
     *
     * @param Report $report
     * @param bool $all
     * @param OutputInterface $output
     * @return void
     */
    private function renderTable(Report $report, bool $all, OutputInterface $output): void
    {
        $counts = $report->getCounts();
        $output->writeln(sprintf(
            '<info>Magento %s -> %s on PHP %s: %d%% ready now (%d ready, %d update, %d blocked, %d ask vendor, '
            . '%d check code)</info>',
            $report->get('current_magento'),
            $report->get('target_magento'),
            $report->get('target_php'),
            $report->getScore(),
            $counts[Status::READY],
            $counts[Status::UPDATE],
            $counts[Status::BLOCKED],
            $counts[Status::VENDOR],
            $counts[Status::REVIEW]
        ));
        $rows = [];
        foreach ($report->getResults() as $result) {
            if (!$all && !$result->needsAction()) {
                continue;
            }
            $todo = $result->getCommand() && $result->getStatus() === Status::UPDATE
                ? $result->getCommand()
                : $result->getNote();
            if ($result->getAbandoned() !== '') {
                $todo .= ' [abandoned' . ($result->getAbandoned() !== 'yes' ? ', use ' . $result->getAbandoned() : '')
                    . ']';
            }
            $rows[] = [
                $result->getName(),
                $result->getInstalled() ?: '-',
                strtoupper($result->getStatus()),
                wordwrap(trim($todo), 70, "\n", true),
            ];
        }
        if (!$rows) {
            $output->writeln('Nothing to do.');
            return;
        }
        $table = new Table($output);
        $table->setHeaders(['Extension or module', 'Installed', 'Status', 'What to do']);
        $table->setRows($rows);
        $table->render();
    }
}
