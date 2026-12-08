<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use MeetMage\UpgradeReadiness\Model\Report;
use MeetMage\UpgradeReadiness\Model\Scanner;
use MeetMage\UpgradeReadiness\Model\Status;

/**
 * Data for the Upgrade Readiness admin page.
 */
class ReportView implements ArgumentInterface
{
    public const HELP_URL = 'https://meetshekhat.com/services/magento-upgrades'
        . '?utm_source=upgrade-readiness&utm_medium=extension&utm_campaign=meetmage';

    /**
     * @var Scanner
     */
    private Scanner $scanner;

    /**
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * @var UrlInterface
     */
    private UrlInterface $url;

    /**
     * @var array<string,string[]>|null
     */
    private ?array $options = null;

    /**
     * @var string
     */
    private string $error = '';

    /**
     * @param Scanner $scanner
     * @param RequestInterface $request
     * @param UrlInterface $url
     */
    public function __construct(Scanner $scanner, RequestInterface $request, UrlInterface $url)
    {
        $this->scanner = $scanner;
        $this->request = $request;
        $this->url = $url;
    }

    /**
     * Upgrade targets: Magento version => PHP versions.
     *
     * @return array<string,string[]>
     */
    public function getTargetOptions(): array
    {
        if ($this->options === null) {
            try {
                $this->options = $this->scanner->getTargetOptions();
            } catch (LocalizedException $e) {
                $this->error = $e->getMessage();
                $this->options = [];
            }
        }
        return $this->options;
    }

    /**
     * Why the target list is unavailable, if it is.
     *
     * @return string
     */
    public function getError(): string
    {
        $this->getTargetOptions();
        return $this->error;
    }

    /**
     * Selected target Magento version.
     *
     * @return string
     */
    public function getSelectedTarget(): string
    {
        $options = $this->getTargetOptions();
        $param = (string) $this->request->getParam('target');
        return isset($options[$param]) ? $param : (string) array_key_first($options);
    }

    /**
     * Selected target PHP version (the newest the target supports by default).
     *
     * @return string
     */
    public function getSelectedPhp(): string
    {
        $supported = $this->getTargetOptions()[$this->getSelectedTarget()] ?? [];
        $param = (string) $this->request->getParam('php');
        if (in_array($param, $supported, true)) {
            return $param;
        }
        return $supported ? (string) end($supported) : '';
    }

    /**
     * The last report for the selected target, if any.
     *
     * @return Report|null
     */
    public function getReport(): ?Report
    {
        $target = $this->getSelectedTarget();
        return $target === '' ? null : $this->scanner->getCached($target, $this->getSelectedPhp());
    }

    /**
     * Installed Magento version and edition.
     *
     * @return string
     */
    public function getCurrentVersion(): string
    {
        return trim($this->scanner->getCurrentVersion() . ' ' . $this->scanner->getEdition());
    }

    /**
     * Installed PHP minor version.
     *
     * @return string
     */
    public function getCurrentPhp(): string
    {
        return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    }

    /**
     * Form action for "Check now".
     *
     * @return string
     */
    public function getRunUrl(): string
    {
        return $this->url->getUrl('meetmage_ur/report/run');
    }

    /**
     * Report page URL (target picker submits here).
     *
     * @return string
     */
    public function getIndexUrl(): string
    {
        return $this->url->getUrl('meetmage_ur/report/index');
    }

    /**
     * CSV download for the selected target.
     *
     * @return string
     */
    public function getExportUrl(): string
    {
        return $this->url->getUrl('meetmage_ur/report/export', [
            'target' => $this->getSelectedTarget(),
            'php' => $this->getSelectedPhp(),
        ]);
    }

    /**
     * Module settings page.
     *
     * @return string
     */
    public function getConfigUrl(): string
    {
        return $this->url->getUrl('adminhtml/system_config/edit', ['section' => 'meetmage_upgradereadiness']);
    }

    /**
     * Link to a fixed-price upgrade service.
     *
     * @return string
     */
    public function getHelpUrl(): string
    {
        return self::HELP_URL;
    }

    /**
     * Human label for a status.
     *
     * @param string $status
     * @return string
     */
    public function getStatusLabel(string $status): string
    {
        $labels = [
            Status::READY => __('Ready'),
            Status::UPDATE => __('Update needed'),
            Status::BLOCKED => __('Blocks upgrade'),
            Status::VENDOR => __('Ask vendor'),
            Status::REVIEW => __('Check code'),
        ];
        return (string) ($labels[$status] ?? $status);
    }

    /**
     * Heading for the overall verdict.
     *
     * @param Report $report
     * @return string
     */
    public function getVerdictText(Report $report): string
    {
        $counts = $report->getCounts();
        switch ($report->getVerdict()) {
            case Report::VERDICT_BLOCKED:
                return (string) __(
                    '%1 extension(s) block the upgrade to Magento %2. Solve these first.',
                    $counts[Status::BLOCKED],
                    $report->get('target_magento')
                );
            case Report::VERDICT_UPDATES:
                return (string) __(
                    'No blockers found. %1 item(s) need an update or a check as part of the upgrade.',
                    count($report->getResults()) - $counts[Status::READY]
                );
            default:
                return (string) __('Every extension already supports Magento %1.', $report->get('target_magento'));
        }
    }
}
