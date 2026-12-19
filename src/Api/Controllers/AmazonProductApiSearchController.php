<?php

namespace WD\AmazonProductApi\Api\Controllers;

use WD\AmazonProductApi\AwsV4;
use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use GuzzleHttp\Client as GuzzleHttpClient;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface;

class SearchItemsRequest {
    public $PartnerType;
    public $PartnerTag;
    public $Marketplace;
    public $Keywords;
    public $SearchIndex;
    public $Availability;
    public $Resources;
}

class AmazonProductApiSearchController implements RequestHandlerInterface
{
    /**
     * @var SettingsRepositoryInterface
     */
    protected $settings;

    public function __construct(SettingsRepositoryInterface $settings)
    {
        $this->settings = $settings;
    }

    /*
     * @param Request $request
     * @return Response
     */
    public function handle(Request $request): Response
    {
        RequestUtil::getActor($request)->assertCan('wd-amazon-product-api.post.useAmazonProductApi');

        $amzWebservices = array(
            'ca' => array('host' => 'webservices.amazon.ca', 'region' => 'us-east-1', 'marketplace' => 'www.amazon.ca'),
            'de' => array('host' => 'webservices.amazon.de', 'region' => 'eu-west-1', 'marketplace' => 'www.amazon.de'),
            'es' => array('host' => 'webservices.amazon.es', 'region' => 'eu-west-1', 'marketplace' => 'www.amazon.es'),
            'fr' => array('host' => 'webservices.amazon.fr', 'region' => 'eu-west-1', 'marketplace' => 'www.amazon.fr'),
            'it' => array('host' => 'webservices.amazon.it', 'region' => 'eu-west-1', 'marketplace' => 'www.amazon.it'),
            'uk' => array('host' => 'webservices.amazon.co.uk', 'region' => 'eu-west-1', 'marketplace' => 'www.amazon.co.uk'),
            'us' => array('host' => 'webservices.amazon.com', 'region' => 'us-east-1', 'marketplace' => 'www.amazon.com'),
        );
        $asin = trim((string) ($request->getQueryParams()['asin'] ?? ''));
        $country = (string) ($request->getQueryParams()['country'] ?? '');
        $userAgent = $request->getHeaderLine('User-Agent');

        if ($asin === '') {
            return new JsonResponse(['exception' => 'no-asin']);
        }

        if (!isset($amzWebservices[$country])) {
            return new JsonResponse(['exception' => 'no-country']);
        }

        if (!$this->settings->get('wd-amazon-product-api.partnerTag.'.$country)) {
            return new JsonResponse(['exception' => 'undefined-partnerTag']);
        }

        // create search item request
        $searchItemRequest = new SearchItemsRequest();
        $searchItemRequest->PartnerType = "Associates";
        $searchItemRequest->PartnerTag = $this->settings->get('wd-amazon-product-api.partnerTag.'.$country);
        $searchItemRequest->Marketplace = $amzWebservices[$country]['marketplace'];
        $searchItemRequest->Keywords = $asin;
        $searchItemRequest->SearchIndex = "All";
        $searchItemRequest->Availability = "IncludeOutOfStock";
        $searchItemRequest->Resources = [
            "Images.Primary.Large",
            // "Images.Variants.Large",
            // "ItemInfo.ByLineInfo",
            // "ItemInfo.ContentInfo",
            // "ItemInfo.ContentRating",
            // "ItemInfo.Features",
            // "ItemInfo.ManufactureInfo",
            // "ItemInfo.ProductInfo",
            // "ItemInfo.TechnicalInfo",
            "ItemInfo.Title",
            "Offers.Listings.Price",
            "Offers.Listings.SavingBasis",
            // "SearchRefinements",
        ];
        $payload = json_encode($searchItemRequest);

        // host & path
        $host = $amzWebservices[$country]['host'];
        $path = "/paapi5/searchitems";

        // AWS Signature Version 4 code to sign request to AWS
        $awsv4 = new AwsV4($this->settings->get('wd-amazon-product-api.accessKey'), $this->settings->get('wd-amazon-product-api.secretKey'));
        $awsv4->setRegionName($amzWebservices[$country]['region']);
        $awsv4->setServiceName("ProductAdvertisingAPI");
        $awsv4->setPath($path);
        $awsv4->setPayload($payload);
        $awsv4->setRequestMethod("POST");
        $awsv4->addHeader('content-encoding', 'amz-1.0');
        $awsv4->addHeader('content-type', 'application/json; charset=utf-8');
        $awsv4->addHeader('host', $host);
        $awsv4->addHeader('x-amz-target', 'com.amazon.paapi5.v1.ProductAdvertisingAPIv1.SearchItems');
        $headers = $awsv4->getHeaders();

        $headerString = "";
        foreach ($headers as $key => $value) {
            $headerString .= $key . ': ' . $value . "\r\n";
        }
        $params = array(
            'http' => array (
                'header' => $headerString,
                'method' => 'POST',
                'content' => $payload
            )
        );
        $stream = stream_context_create($params);

        // fallback URL for HTML scraping
        $fallbackScrapingUrl = 'https://'.$amzWebservices[$country]['marketplace'].'/dp/'.rawurlencode($asin);

        // Request Amazon Product Advertising API
        $fp = @fopen('https://'.$host.$path, 'rb', false, $stream);
        if ($fp === false) {
            return $this->handleHtmlScrapingFallback($fallbackScrapingUrl, $userAgent);
        }

        $response = @stream_get_contents($fp);
        fclose($fp);
        if ($response === false) {
            return $this->handleHtmlScrapingFallback($fallbackScrapingUrl, $userAgent);
        }

        // return results
        $resultObject = json_decode($response, true);
        $item = $resultObject['SearchResult']['Items'][0] ?? null;

        // no result: probably no qualified sales on partnerTag, or an API error
        if (!is_array($resultObject) || !empty($resultObject['Errors']) || !is_array($item) || empty($item['DetailPageURL'])) {
            return $this->handleHtmlScrapingFallback($fallbackScrapingUrl, $userAgent);
        }

        $listing = $item['Offers']['Listings'][0] ?? [];

        return new JsonResponse([
            'resultUrl'         => strtok($item['DetailPageURL'], '?'),
            'resultImage'       => $item['Images']['Primary']['Large']['URL'] ?? null,
            'resultTitle'       => $item['ItemInfo']['Title']['DisplayValue'] ?? null,
            'resultPrice'       => $this->formatAmount($listing['Price']['DisplayAmount'] ?? null),
            'resultSavings'     => $this->formatAmount($listing['Price']['Savings']['DisplayAmount'] ?? null),
            'resultSavingBasis' => $this->formatAmount($listing['SavingBasis']['DisplayAmount'] ?? null),
            'resultObject'      => $resultObject
        ]);
    }

    /**
     * Null-safe wrapper for the legacy decimal replacement ('.' -> ',').
     *
     * TODO: This is not locale-aware: "$12.99" becomes "$12,99", "$1,234.56" becomes "$1,234,56".
     * Better: use the numeric `Amount` and `Currency` fields from the API response and format them
     * with \NumberFormatter (ext-intl) in the forum/user locale, so the number matches the translated
     * text it is inserted into. Fall back to `DisplayAmount` if `Amount` is missing.
     *
     * Note: The Product Advertising API (PA-API 5) has been deprecated by Amazon and currently only
     * the HTML scraping fallback is in use, which does not return prices at all. This should be
     * addressed as part of a larger rework based on Amazon's current APIs.
     */
    private function formatAmount(?string $amount): ?string
    {
        return $amount === null ? null : str_replace('.', ',', $amount);
    }

    private function handleHtmlScrapingFallback(string $resultUrl, string $userAgent): Response
    {
        try {
            $guzzleResponse = (new GuzzleHttpClient())->request('GET', $resultUrl, [
                'headers' => [
                    'User-Agent' => $userAgent,
                ],
                'timeout' => 10,
            ]);
        } catch (\Throwable $th) {
            return new JsonResponse(['exception' => 'html-scraping-fallback-error']);
        }

        if ($guzzleResponse->getStatusCode() != 200) {
            return new JsonResponse(['exception' => 'html-scraping-fallback-error']);
        }

        // HTML is often wonky, this suppresse a lot of warnings
        libxml_use_internal_errors(true);

        $parsedHtml = new \DOMDocument();
        $parsedHtml->loadHTML((string)$guzzleResponse->getBody());
        $xpath = new \DOMXPath($parsedHtml);

        // Image
        $resultImage = null;
        $imageNode = $xpath->query('//img[@id="landingImage"]')->item(0);
        if ($imageNode instanceof \DOMElement) {
            $resultImage = str_replace('_SL1500_', '_SL500_', $imageNode->getAttribute('data-old-hires'));
            if (!$resultImage) {
                $resultImage = str_replace('_SX300_SY300_QL70_ML2_', '_SL500_', $imageNode->getAttribute('src'));
            }
            if (!$resultImage) {
                $resultImage = str_replace('_SX342_', '_SL500_', $imageNode->getAttribute('src'));
            }
        }

        // Title
        $titleNode = $xpath->query('//span[@id="productTitle"]')->item(0);
        $resultTitle = $titleNode ? trim($titleNode->nodeValue) : null;

        // Price & Savings: not scraped yet, Amazon's markup is not reliable enough
        // $resultPrice = trim($xpath->query('//span[@class="a-offscreen"]')->item(0)->nodeValue);
        // $resultSavingBasis = trim($xpath->query('//span[@class="a-offscreen"]')->item(1)->nodeValue);

        if (!$resultImage || !$resultTitle) {
            return new JsonResponse(['exception' => 'html-scraping-fallback-error']);
        }

        return new JsonResponse([
            'resultUrl'     => $resultUrl,
            'resultImage'   => $resultImage,
            'resultTitle'   => $resultTitle,
            'resultPrice'   => null,
            'resultSavingBasis' => null,
        ]);
    }
}
