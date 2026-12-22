<?php

namespace App\EventSubscriber;

use App\Lib\Backup\DatabaseBackup;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Daily backup of the database after the first request of a day. kernel.terminate runs after the
 * response has been sent, so the page doesn't wait. Data only changes through requests, so a copy
 * before the first one of the day misses nothing. A failure is logged and never breaks a page.
 */
final class DailyBackupSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly DatabaseBackup $backup,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'onTerminate'];
    }

    public function onTerminate(TerminateEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        try {
            if (null !== $file = $this->backup->dailyIfDue()) {
                $this->logger->info('Daily database backup written to {file}', ['file' => $file]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Daily database backup failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
