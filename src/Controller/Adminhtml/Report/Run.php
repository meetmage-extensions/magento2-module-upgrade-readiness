<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use MeetMage\UpgradeReadiness\Model\Scanner;

/**
 * "Check now" button (POST with the admin form key).
 */
class Run extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_UpgradeReadiness::report';

    /**
     * @var Scanner
     */
    private Scanner $scanner;

    /**
     * @param Action\Context $context
     * @param Scanner $scanner
     */
    public function __construct(Action\Context $context, Scanner $scanner)
    {
        parent::__construct($context);
        $this->scanner = $scanner;
    }

    /**
     * Run the check for the selected target and show the report.
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $magento = (string) $this->getRequest()->getParam('target');
        $php = (string) $this->getRequest()->getParam('php');
        $params = [];
        try {
            $report = $this->scanner->scan($magento, $php, true);
            $params = ['target' => $report->get('target_magento'), 'php' => $report->get('target_php')];
            $counts = $report->getCounts();
            $this->messageManager->addSuccessMessage((string) __(
                'Checked %1 extensions and modules for Magento %2 on PHP %3: %4 ready, %5 blocking.',
                count($report->getResults()),
                $report->get('target_magento'),
                $report->get('target_php'),
                $counts['ready'],
                $counts['blocked']
            ));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage((string) __('The check could not run: %1', $e->getMessage()));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index', $params);
    }
}
