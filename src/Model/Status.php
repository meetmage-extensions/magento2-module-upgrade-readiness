<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

/**
 * Readiness status of one extension (constants only).
 */
class Status
{
    /** The installed version already supports the target. */
    public const READY = 'ready';

    /** A newer version on Packagist supports the target: update it as part of the upgrade. */
    public const UPDATE = 'update';

    /** No published version supports the target yet: it blocks the upgrade. */
    public const BLOCKED = 'blocked';

    /** The installed version doesn't support the target and the package isn't on Packagist: ask the vendor. */
    public const VENDOR = 'vendor';

    /** Custom code in app/code that needs changes or a manual check. */
    public const REVIEW = 'review';

    /** Display order, worst first. */
    public const ORDER = [self::BLOCKED, self::VENDOR, self::REVIEW, self::UPDATE, self::READY];
}
