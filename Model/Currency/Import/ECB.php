<?php
/*
 * @package      Webcode_ECBRates
 *
 * @author       Kostadin Bashev (bashev@webcode.bg)
 * @copyright Copyright © 2026 Webcode (https://webcode.bg/)
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace Webcode\ECBRates\Model\Currency\Import;

use Magento\Directory\Model\Currency\Import\AbstractImport;
use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\HTTP\Client\CurlFactory;
use Webcode\ECBRates\Model\ECB\RatesParser;

/**
 * Currency rate import service "ecb": European Central Bank daily reference rates, cross rates through EUR.
 */
class ECB extends AbstractImport
{
    public const URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    private const TIMEOUT = 20;

    /** @var array<string, float>|null units per 1 EUR; [] once the download failed */
    private ?array $table = null;

    /**
     * @param CurrencyFactory $currencyFactory
     * @param CurlFactory $curlFactory
     * @param RatesParser $parser
     */
    public function __construct(
        CurrencyFactory $currencyFactory,
        private readonly CurlFactory $curlFactory,
        private readonly RatesParser $parser
    ) {
        parent::__construct($currencyFactory);
    }

    /**
     * One download for every pair, and none of the core's set_time_limit()/ini_restore() calls.
     *
     * @return array<string, array<string, float|null>>
     */
    public function fetchRates()
    {
        $data = [];
        $currencies = $this->_getCurrencyCodes();
        foreach ($this->_getDefaultCurrencyCodes() as $currencyFrom) {
            $data[$currencyFrom] = [];
            foreach ($currencies as $currencyTo) {
                $data[$currencyFrom][$currencyTo] = $currencyFrom === $currencyTo
                    ? 1.0
                    : $this->_convert($currencyFrom, $currencyTo);
            }
            ksort($data[$currencyFrom]);
        }

        return $data;
    }

    /**
     * Rate from one currency to another through EUR, null when the ECB does not quote one of them.
     *
     * @param string $currencyFrom
     * @param string $currencyTo
     * @return float|null
     */
    protected function _convert($currencyFrom, $currencyTo)
    {
        $table = $this->table();
        if (!$table) {
            return null;
        }
        foreach ([$currencyFrom, $currencyTo] as $code) {
            if (!isset($table[$code])) {
                $this->_messages[] = __('We can\'t retrieve a rate from %1 for %2.', self::URL, $code);
                return null;
            }
        }

        return round($table[$currencyTo] / $table[$currencyFrom], 12);
    }

    /**
     * Units per 1 EUR, downloaded once per run; [] after a failed download, with the reason in the messages.
     *
     * @return array<string, float>
     */
    private function table(): array
    {
        if ($this->table !== null) {
            return $this->table;
        }
        $this->table = [];
        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(self::TIMEOUT);
            $curl->get(self::URL);
            if ($curl->getStatus() !== 200) {
                throw new \UnexpectedValueException('HTTP ' . $curl->getStatus());
            }
            $this->table = $this->parser->parse($curl->getBody())['rates'];
        } catch (\Exception $e) {
            $this->_messages[] = __('We can\'t retrieve rates from %1: %2', self::URL, $e->getMessage());
        }

        return $this->table;
    }
}
