<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * MoneyMate has no login (it only listens on this Mac), so any website open in the browser could
 * send requests to it: change data, or start a bank fetch that sends a TAN request to the phone.
 * Requests from other sites are refused, for every route; a link from another site only opens the
 * start page. Browsers say where a request comes from in Sec-Fetch-Site; older ones only in Origin.
 * Requests without either (tests, curl) are not from a web page and pass.
 *
 * Also sets the security headers: no framing (clickjacking), no embedding by other sites.
 */
final class CrossSiteRequestSubscriber implements EventSubscriberInterface
{
    private const HEADERS = [
        'Content-Security-Policy' => "frame-ancestors 'none'",
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    public static function getSubscribedEvents(): array
    {
        return [
            // before routing and the firewall: nothing of the app runs for a refused request
            KernelEvents::REQUEST => ['onRequest', 256],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();

        if (self::isFromThisApp($request)) {
            return;
        }

        if ($request->isMethod('GET') && 'navigate' === $request->headers->get('Sec-Fetch-Mode') && 'document' === $request->headers->get('Sec-Fetch-Dest')) {
            if ('/' !== $request->getPathInfo()) {
                $event->setResponse(new RedirectResponse($request->getBaseUrl().'/'));
            }

            return;
        }

        $event->setResponse(new Response('Requests from other websites are not accepted.', Response::HTTP_FORBIDDEN, ['Content-Type' => 'text/plain']));
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $headers = $event->getResponse()->headers;
        foreach (self::HEADERS as $name => $value) {
            if (!$headers->has($name)) {
                $headers->set($name, $value);
            }
        }
    }

    private static function isFromThisApp(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');
        if (null !== $site) {
            // "same-site" is not enough: another server on localhost (other port) is the same site
            return 'same-origin' === $site || 'none' === $site;
        }

        $origin = $request->headers->get('Origin');

        return null === $origin || $origin === $request->getSchemeAndHttpHost();
    }
}
