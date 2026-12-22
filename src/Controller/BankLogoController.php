<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the bank logos from the data directory (BankLogoFetcher): the code
 * folder, public/ included, is read-only in the Mac app.
 */
final class BankLogoController extends AbstractController
{
    private const CONTENT_TYPES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
    ];

    #[Route('/bank-logo/{file}', name: 'app_bank_logo', requirements: ['file' => '[a-z0-9-]+\.(png|jpg|gif|webp|ico)'], methods: ['GET'])]
    public function show(string $file, #[Autowire('%app.data_dir%/bank-logos')] string $logoDir): BinaryFileResponse
    {
        $path = $logoDir.'/'.$file;
        if (!is_file($path)) {
            throw $this->createNotFoundException('Bank logo not found.');
        }

        // the file name contains a hash of the content: a new logo gets a new name
        $response = new BinaryFileResponse($path, headers: [
            'Content-Type' => self::CONTENT_TYPES[pathinfo($file, PATHINFO_EXTENSION)],
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPublic();
        $response->setMaxAge(31536000);
        $response->setImmutable();

        return $response;
    }
}
