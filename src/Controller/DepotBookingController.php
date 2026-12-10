<?php

namespace App\Controller;

use App\Config\SubAccountUsage;
use App\Entity\SecurityTransaction;
use App\Entity\SubAccount;
use App\Form\SecurityTransactionType;
use App\Lib\Manager\DepotBookingManager;
use App\Repository\SecurityTransactionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * All buys, sells and dividends of a depot, with corrections by hand.
 */
#[Route('/depot')]
class DepotBookingController extends AbstractController
{
    #[Route('/{id}/bookings', name: 'app_depot_bookings', methods: ['GET'])]
    public function index(SubAccount $depot, SecurityTransactionRepository $repository): Response
    {
        $this->assertDepot($depot);

        return $this->render('depot/bookings.html.twig', [
            'depot' => $depot,
            'bookings' => $repository->findLatest($depot, withIgnored: true),
        ]);
    }

    #[Route('/{id}/bookings/new', name: 'app_depot_booking_new', methods: ['GET', 'POST'])]
    public function new(Request $request, SubAccount $depot, DepotBookingManager $manager): Response
    {
        $this->assertDepot($depot);
        $booking = (new SecurityTransaction())->setDate(new \DateTimeImmutable('today'));
        $form = $this->createForm(SecurityTransactionType::class, $booking, [
            'action' => $this->generateUrl('app_depot_booking_new', ['id' => $depot->getId()]),
        ]);

        return $this->handle($request, $form, $depot, $booking, $manager, 'Booking added.');
    }

    #[Route('/booking/{id}/edit', name: 'app_depot_booking_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SecurityTransaction $booking, DepotBookingManager $manager): Response
    {
        $form = $this->createForm(SecurityTransactionType::class, $booking, [
            'action' => $this->generateUrl('app_depot_booking_edit', ['id' => $booking->getId()]),
        ]);

        return $this->handle($request, $form, $booking->getDepot(), $booking, $manager, 'Booking saved.');
    }

    #[Route('/booking/{id}/delete', name: 'app_depot_booking_delete', methods: ['POST'])]
    public function delete(Request $request, SecurityTransaction $booking, DepotBookingManager $manager): Response
    {
        if ($this->isCsrfTokenValid('booking-'.$booking->getId(), $request->request->getString('_token'))) {
            $deleted = $manager->remove($booking);
            $this->addFlash('success', $deleted ? 'Booking deleted.' : 'Booking ignored. It stays linked to its bank booking and can be restored.');
        }

        return $this->redirectToRoute('app_depot_bookings', ['id' => $booking->getDepot()->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/booking/{id}/restore', name: 'app_depot_booking_restore', methods: ['POST'])]
    public function restore(Request $request, SecurityTransaction $booking, DepotBookingManager $manager): Response
    {
        if ($this->isCsrfTokenValid('booking-'.$booking->getId(), $request->request->getString('_token'))) {
            $manager->restore($booking);
            $this->addFlash('success', 'Booking restored.');
        }

        return $this->redirectToRoute('app_depot_bookings', ['id' => $booking->getDepot()->getId()], Response::HTTP_SEE_OTHER);
    }

    private function handle(Request $request, FormInterface $form, SubAccount $depot, SecurityTransaction $booking, DepotBookingManager $manager, string $message): Response
    {
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $manager->save($depot, $booking, $form->get('isin')->getData(), $form->get('securityName')->getData());
            $this->addFlash('success', $message);

            return $this->redirectToRoute('app_depot_bookings', ['id' => $depot->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('depot/booking_modal.html.twig', [
            'form' => $form,
            'booking' => $booking,
            'depot' => $depot,
        ]);
    }

    private function assertDepot(SubAccount $subAccount): void
    {
        if (SubAccountUsage::DEPOT !== $subAccount->getUsage()) {
            throw $this->createNotFoundException('Not a depot.');
        }
    }
}
