<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use MeetMage\UpgradeReadiness\Model\Scanner;

/**
 * Download the last report for a target as CSV (for an upgrade plan or a quote request).
 */
class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_UpgradeReadiness::report';

    /**
     * @var Scanner
     */
    private Scanner $scanner;

    /**
     * @var FileFactory
     */
    private FileFactory $fileFactory;

    /**
     * @param Action\Context $context
     * @param Scanner $scanner
     * @param FileFactory $fileFactory
     */
    public function __construct(Action\Context $context, Scanner $scanner, FileFactory $fileFactory)
    {
        parent::__construct($context);
        $this->scanner = $scanner;
        $this->fileFactory = $fileFactory;
    }

    /**
     * Send the CSV file.
     *
     * @return ResponseInterface|ResultInterface
     */
    public function execute()
    {
        $magento = (string) $this->getRequest()->getParam('target');
        $php = (string) $this->getRequest()->getParam('php');
        $report = $this->scanner->getCached($magento, $php);
        if ($report === null) {
            $this->messageManager->addErrorMessage((string) __('Run the check first.'));
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }

        $rows = [['Package or module', 'Source', 'Installed', 'Status', 'Update to', 'Latest', 'Abandoned',
            'Conflicts', 'Note']];
        foreach ($report->getResults() as $result) {
            $rows[] = [
                $result->getName(),
                $result->getSource(),
                $result->getInstalled(),
                $result->getStatus(),
                $result->getRecommended(),
                $result->getLatest(),
                $result->getAbandoned(),
                implode('; ', $result->getConflicts()),
                $result->getNote(),
            ];
        }
        $csv = '';
        foreach ($rows as $row) {
            $csv .= implode(',', array_map([$this, 'csvCell'], $row)) . "\n";
        }
        $file = sprintf('upgrade-readiness-%s-php%s.csv', $report->get('target_magento'), $report->get('target_php'));
        return $this->fileFactory->create(
            preg_replace('/[^A-Za-z0-9._-]/', '', $file) ?: 'upgrade-readiness.csv',
            $csv,
            DirectoryList::VAR_DIR,
            'text/csv'
        );
    }

    /**
     * Quote a CSV cell, and stop spreadsheet formulas (cells starting with = + - @).
     *
     * @param string $value
     * @return string
     */
    public function csvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            $value = "'" . $value;
        }
        return '"' . str_replace('"', '""', $value) . '"';
    }
}
