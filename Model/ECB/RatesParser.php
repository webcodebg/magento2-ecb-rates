<?php
/*
 * @package      Webcode_ECBRates
 *
 * @author       Kostadin Bashev (bashev@webcode.bg)
 * @copyright Copyright © 2026 Webcode (https://webcode.bg/)
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace Webcode\ECBRates\Model\ECB;

/**
 * Reads the ECB daily reference rates (eurofxref-daily.xml) into units of each currency per 1 EUR.
 */
class RatesParser
{
    /** Irrevocable BGN/EUR conversion rate; the ECB stopped quoting BGN once Bulgaria joined the euro. */
    public const BGN_PER_EUR = 1.95583;

    /**
     * Rates of one daily document, EUR included as 1 and BGN filled in when the ECB does not quote it.
     *
     * @param string $xml
     * @return array{date: string, rates: array<string, float>}
     * @throws \UnexpectedValueException
     */
    public function parse(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if ($doc === false) {
            throw new \UnexpectedValueException('The ECB answer is not XML.');
        }

        $date = '';
        $rates = ['EUR' => 1.0];
        // Cube/Cube[@time]/Cube[@currency][@rate]; the ECB envelope namespaces are not needed for that
        foreach ($doc->xpath('//*[local-name()="Cube"][@currency][@rate]') ?: [] as $cube) {
            $code = strtoupper((string) $cube['currency']);
            $rate = (float) (string) $cube['rate'];
            if (preg_match('/^[A-Z]{3}$/', $code) && $rate > 0) {
                $rates[$code] = $rate;
            }
        }
        foreach ($doc->xpath('//*[local-name()="Cube"][@time]') ?: [] as $cube) {
            $date = (string) $cube['time'];
            break;
        }
        if (count($rates) < 2) {
            throw new \UnexpectedValueException('The ECB answer carries no rates.');
        }
        $rates['BGN'] ??= self::BGN_PER_EUR;

        return ['date' => $date, 'rates' => $rates];
    }
}
