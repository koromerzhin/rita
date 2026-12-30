<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class FreeGamesConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    public static function widgetId(): string
    {
        return 'free_games';
    }

    public function fetch(): array
    {
        $ua = 'Rita/1.0 (https://github.com/koromerzhin/rita)';

        $gpData = null;
        $gpOk = false;
        $csData = null;
        $csOk = false;
        $partial = null;

        // GamerPower
        try {
            $resp = $this->httpClient->request('GET', 'https://www.gamerpower.com/api/giveaways', [
                'query' => ['platform' => 'pc', 'type' => 'game'],
            ]);
            if ($resp->getStatusCode() < 400) {
                $json = $resp->toArray(false);
                if (is_array($json) && array_is_list($json)) {
                    $gpData = $json;
                    $gpOk = true;
                } else {
                    $gpOk = false;
                }
            } else {
                $gpOk = false;
            }
        } catch (\Throwable) {
            $gpOk = false;
        }

        // CheapShark
        try {
            $resp = $this->httpClient->request('GET', 'https://www.cheapshark.com/api/1.0/deals', [
                'query' => [
                    'storeID' => 1,
                    'upperPrice' => 30,
                    'metacritic' => 50,
                    'pageSize' => 15,
                    'pageNumber' => 0,
                ],
                'headers' => ['User-Agent' => $ua],
            ]);
            if ($resp->getStatusCode() < 400) {
                $json = $resp->toArray(false);
                if (is_array($json) && array_is_list($json) && (!isset($json[0]) || is_array($json[0]))) {
                    // reject object-error responses that are arrays but contain error key
                    if (isset($json[0]) && is_array($json[0]) && array_key_exists('error', $json[0]) && count($json) === 1 && !isset($json[0]['title'])) {
                        $csOk = false;
                    } else {
                        $csData = $json;
                        $csOk = true;
                    }
                } else {
                    $csOk = false;
                }
            } else {
                $csOk = false;
            }
        } catch (\Throwable) {
            $csOk = false;
        }

        // Ensure CheapShark object-error (HTTP 200 body {"error":...}) treated as failure
        if (is_array($csData) && array_is_list($csData) && count($csData) === 1 && is_array($csData[0]) && isset($csData[0]['error']) && !isset($csData[0]['title'])) {
            $csOk = false;
            $csData = null;
        }

        if (!$gpOk && !$csOk) {
            throw new \RuntimeException('GamerPower et CheapShark inaccessibles');
        }

        $giveaways = [];
        if ($gpOk && is_array($gpData)) {
            $i = 0;
            foreach ($gpData as $g) {
                if ($i >= 12) {
                    break;
                }
                if (!is_array($g)) {
                    continue;
                }
                $desc = (string) ($g['description'] ?? '');
                $desc = html_entity_decode(strip_tags($desc), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $desc = preg_replace('/\s+/u', ' ', $desc) ?? $desc;
                $desc = trim($desc);
                if (mb_strlen($desc) > 220) {
                    $desc = mb_substr($desc, 0, 220);
                }
                $worth = (string) ($g['worth'] ?? '');
                $endDate = (string) ($g['end_date'] ?? '');
                $endIso = null;
                if ($endDate !== '' && strtoupper($endDate) !== 'N/A') {
                    $ts = strtotime($endDate);
                    if ($ts !== false) {
                        $endIso = (new \DateTimeImmutable('@' . $ts))->format(DATE_ATOM);
                    }
                }
                $url = (string) ($g['open_giveaway_url'] ?? '');
                if ($url === '') {
                    $url = 'https://www.gamerpower.com/giveaway/' . (string) ($g['id'] ?? '');
                }
                $giveaways[] = [
                    'id' => (string) ($g['id'] ?? ''),
                    'title' => (string) ($g['title'] ?? ''),
                    'worth' => $worth,
                    'thumbnail' => (string) ($g['thumbnail'] ?? ''),
                    'description' => $desc,
                    'platforms' => (string) ($g['platforms'] ?? ''),
                    'endDateIso' => $endIso,
                    'url' => $url,
                ];
                ++$i;
            }
        } else {
            $partial = 'GamerPower momentanément indisponible';
        }

        $deals = [];
        if ($csOk && is_array($csData)) {
            foreach ($csData as $d) {
                if (!is_array($d)) {
                    continue;
                }
                $steamAppId = (string) ($d['steamAppID'] ?? '');
                if ($steamAppId === '' || $steamAppId === '0') {
                    continue;
                }
                $deals[] = [
                    'dealId' => (string) ($d['dealID'] ?? ''),
                    'title' => (string) ($d['title'] ?? ''),
                    'salePrice' => (float) ($d['salePrice'] ?? 0),
                    'normalPrice' => (float) ($d['normalPrice'] ?? 0),
                    'savingsPercent' => (int) round((float) ($d['savings'] ?? 0)),
                    'steamAppId' => $steamAppId,
                    'thumb' => (string) ($d['thumb'] ?? ''),
                    'metacriticScore' => (int) ($d['metacriticScore'] ?? 0),
                    'steamRatingText' => (string) ($d['steamRatingText'] ?? ''),
                    'steamUrl' => 'https://store.steampowered.com/app/' . $steamAppId . '/',
                    'dealUrl' => 'https://www.cheapshark.com/redirect?dealID=' . rawurlencode((string) ($d['dealID'] ?? '')),
                ];
            }
        } else {
            $partial = $partial !== null ? $partial . '; CheapShark momentanément indisponible' : 'CheapShark momentanément indisponible';
        }

        $out = ['giveaways' => $giveaways, 'deals' => $deals];
        if ($partial !== null && ($gpOk xor $csOk)) {
            $out['_partialError'] = $partial;
        }

        return $out;
    }
}
