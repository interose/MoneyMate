<?php

namespace App\Lib\Depot;

use App\Config\AssetType;
use App\Entity\Asset;
use App\Repository\AssetRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds an asset by ISIN or creates it (persisted, not flushed). Also knows what an ISIN
 * looks like, so booking texts can be searched for ones the depot listing never showed.
 */
final class AssetResolver
{
    /** After the word ISIN it may be glued to the next word ("ISINIE00BYZK4552ISHS"), elsewhere it must stand alone */
    private const ISIN_AFTER_LABEL = '/ISIN[:\s]*([A-Z]{2}[A-Z0-9]{9}[0-9])/';
    private const ISIN = '/(?<![A-Z0-9])([A-Z]{2}[A-Z0-9]{9}[0-9])(?![A-Z0-9])/';

    /** @var array<string, Asset> created in this request, not yet flushed */
    private array $created = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AssetRepository $assetRepository,
    ) {
    }

    /**
     * @param string|null $name the bank's name; the ISIN stands in until a depot listing names it
     */
    public function resolve(string $isin, ?string $name = null): Asset
    {
        $isin = strtoupper(trim($isin));
        $created = $this->created[$isin] ?? null;
        // forget it when the entity manager was cleared meanwhile (dry run of the PDF import)
        $asset = $created && $this->entityManager->contains($created) ? $created : $this->assetRepository->findOneBy(['isin' => $isin]);
        if ($asset) {
            return $asset;
        }

        $name = trim((string) $name) ?: $isin;
        $asset = (new Asset())->setIsin($isin)->setName($name)->setType(AssetType::guess($name));
        $this->entityManager->persist($asset);

        return $this->created[$isin] = $asset;
    }

    /**
     * Valid ISINs in a text, in order of appearance (IBANs and reference numbers don't pass the check digit).
     *
     * @return string[]
     */
    public static function findIsins(string $text): array
    {
        $text = strtoupper($text);
        preg_match_all(self::ISIN_AFTER_LABEL, $text, $labelled);
        preg_match_all(self::ISIN, $text, $standalone);

        return array_values(array_unique(array_filter([...$labelled[1], ...$standalone[1]], self::isValidIsin(...))));
    }

    /**
     * ISO 6166: letters become numbers (A=10 … Z=35), then the Luhn check over all digits.
     */
    public static function isValidIsin(string $isin): bool
    {
        $isin = strtoupper(trim($isin));
        if (!preg_match('/^[A-Z]{2}[A-Z0-9]{9}[0-9]$/', $isin)) {
            return false;
        }

        $digits = '';
        foreach (str_split($isin) as $char) {
            $digits .= ctype_digit($char) ? $char : (string) (ord($char) - 55);
        }

        $sum = 0;
        $double = false;
        for ($i = strlen($digits) - 1; $i >= 0; --$i) {
            $n = (int) $digits[$i];
            if ($double) {
                $n *= 2;
                $n = $n > 9 ? $n - 9 : $n;
            }
            $sum += $n;
            $double = !$double;
        }

        return 0 === $sum % 10;
    }
}
