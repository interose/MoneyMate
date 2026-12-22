<?php

namespace App\EventSubscriber;

use App\Service\EncryptionKeyMismatchException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

/**
 * A wrong APP_DB_ENCRYPTION_KEY gets a page that says so instead of a bare error 500.
 */
final class EncryptionKeyMismatchSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Environment $twig,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onException'];
    }

    public function onException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        while (null !== $exception && !$exception instanceof EncryptionKeyMismatchException) {
            $exception = $exception->getPrevious();
        }
        if (null === $exception) {
            return;
        }

        // the response stops the error listener, so log here (the message never contains the key)
        $this->logger->critical($exception->getMessage());
        $event->setResponse(new Response($this->twig->render('error/encryption_key.html.twig'), Response::HTTP_SERVICE_UNAVAILABLE));
    }
}
