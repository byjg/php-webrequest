<?php

namespace ByJG\WebRequest;

use ByJG\WebRequest\Exception\CurlException;
use ByJG\WebRequest\Exception\NetworkException;
use ByJG\WebRequest\Exception\RequestException;
use ByJG\WebRequest\Psr7\NullStream;
use Composer\InstalledVersions;
use CurlHandle;
use InvalidArgumentException;
use Override;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

class HttpClient implements ClientInterface
{
    use ParseCurlTrait;

    protected array $defaultCurlOptions = [];
    protected array $curlOptions = [];

    protected RequestInterface $request;

    /**
     * @return HttpClient
     */
    public static function getInstance(): HttpClient
    {
        return new HttpClient();
    }


    /**
     * Set the CURLOPT_FOLLOWLOCATION
     *
     * @return static
     */
    public function withNoFollowRedirect(): static
    {
        $this->withCurlOption(CURLOPT_FOLLOWLOCATION, false);
        return $this;
    }

    /**
     * @return $this
     */
    public function withNoSSLVerification(): HttpClient
    {
        $this->withCurlOption(CURLOPT_SSL_VERIFYHOST, 0);
        $this->withCurlOption(CURLOPT_SSL_VERIFYPEER, 0);
        return $this;
    }

    /**
     * Setting the Proxy
     *
     * The full representation of the proxy is scheme://url:port,
     * but the only required is the URL;
     *
     * Some examples:
     *    my.proxy.com
     *    my.proxy.com:1080
     *    https://my.proxy.com:1080
     *    socks4://my.proxysocks.com
     *    socks5://my.proxysocks.com
     *
     * @param UriInterface $uri
     * @return HttpClient
     */
    public function withProxy(UriInterface $uri): HttpClient
    {
        if ($uri->getUserInfo() != "") {
            [$user, $password] = $this->splitUserInfo($uri);
            $this->withCurlOption(CURLOPT_PROXYUSERNAME, $user);
            $this->withCurlOption(CURLOPT_PROXYPASSWORD, $password);
        }
        $this->withCurlOption(CURLOPT_PROXY, $uri);
        return $this;
    }

    public function withCurlOption(int $key, $value): HttpClient
    {
        if (!is_null($value)) {
            $this->defaultCurlOptions[$key] = $value;
        } else {
            unset($this->defaultCurlOptions[$key]);
        }

        return $this;
    }

    public function withoutCurlOption(int $key): HttpClient
    {
        return $this->withCurlOption($key, null);
    }


    /**
     * @param RequestInterface $request
     * @return ResponseInterface
     * @throws RequestException
     * @throws NetworkException
     */
    #[Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $curlHandle = $this->createCurlHandle($request);

        $result = curl_exec($curlHandle);
        $error = curl_error($curlHandle);
        if ($result === false) {
            throw new NetworkException($this->request, "CURL - " . $error);
        }

        return $this->parseCurl((string)$result, $curlHandle);
    }

    /**
     * Start the request and return at once. The requests sent this way run in parallel (curl_multi)
     * while HttpPromise::await() is called; the promise is fulfilled with the response, or rejected
     * with a NetworkException.
     *
     * @param RequestInterface $request
     * @return HttpPromise
     * @throws RequestException
     * @throws CurlException
     */
    public function sendAsync(RequestInterface $request): HttpPromise
    {
        return CurlMultiLoop::getInstance()->add($this->createCurlHandle($request), $request);
    }

    /**
     * @param RequestInterface $request
     * @return CurlHandle
     * @throws RequestException
     */
    public function createCurlHandle(RequestInterface $request): CurlHandle
    {
        $this->request = $request;
        $this->curlOptions = [];
        $this->clearRequestMethod();
        $this->defaultCurlOptions();

        $this->setCredentials();
        $this->setHeaders();
        $this->setMethod();
        $this->setBody();

        return $this->curlInit();
    }



    /**
     * Request the method using the CURLOPT defined previously;
     *
     * @return CurlHandle
     */
    protected function curlInit(): CurlHandle
    {
        $curlHandle = curl_init();
        if ($curlHandle === false) {
            throw new \RuntimeException("Failed to initialize cURL");
        }
        
        curl_setopt($curlHandle, CURLOPT_URL, $this->request->getUri());

        // Set Curl Options
        foreach ($this->curlOptions as $key => $value) {
            curl_setopt($curlHandle, $key, $value);
        }

        return $curlHandle;
    }

    protected function setMethod(): void
    {
        switch ($this->request->getMethod()) {
            case HttpMethod::Post->value:
                $this->setCurl(CURLOPT_POST, true);
                break;
            case HttpMethod::Head->value:
                $this->setCurl(CURLOPT_NOBODY, true);
                $this->setCurl(CURLOPT_WRITEFUNCTION, null);
                $this->setCurl(CURLOPT_READFUNCTION, null);
                $this->setCurl(CURLOPT_FILE, null);
                $this->setCurl(CURLOPT_INFILE, null);
                break;
            case HttpMethod::Get->value:
                break;
            default:
                $this->setCurl(CURLOPT_CUSTOMREQUEST, $this->request->getMethod());
        }
    }

    /**
     * @throws RequestException
     */
    protected function setBody(): void
    {
        $stream = $this->request->getBody();
        if (!$stream instanceof NullStream) {
            if (!$this->getCurl(CURLOPT_POST) && !$this->getCurl(CURLOPT_CUSTOMREQUEST)) {
                throw new RequestException($this->request,"Cannot set body with method GET");
            }
            $this->setCurl(CURLOPT_POSTFIELDS, $stream->getContents());
        }
    }


    /**
     * Defines Basic credentials for access the service.
     */
    protected function setCredentials(): void
    {
        $uri = $this->request->getUri();
        if ($uri->getUserInfo() != "") {
            [$user, $password] = $this->splitUserInfo($uri);
            $this->setCurl(CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            $this->setCurl(CURLOPT_USERNAME, $user);
            $this->setCurl(CURLOPT_PASSWORD, $password);
        }
    }

    /**
     * The user and password of a URI, decoded: curl wants the plain values, while the PSR-7 userinfo
     * is percent-encoded "user[:password]" (the first ':' separates them, a ':' in the user is encoded).
     *
     * @return array{string, string}
     */
    protected function splitUserInfo(UriInterface $uri): array
    {
        $parts = explode(':', $uri->getUserInfo(), 2);
        return [rawurldecode($parts[0]), rawurldecode($parts[1] ?? '')];
    }

    protected function setHeaders(): void
    {
        $headers = $this->request->getHeaders();
        $resultHeaders = [];
        foreach ($headers as $key => $value) {
            if (strcasecmp($key, "Referer") === 0) {
                $this->setCurl(CURLOPT_REFERER, $this->request->getHeaderLine($key));
                continue;
            }
            if (strcasecmp($key, "User-Agent") === 0) {
                $this->setCurl(CURLOPT_USERAGENT, $this->request->getHeaderLine($key));
                continue;
            }

            $resultHeaders[] = $key . ": " . $this->request->getHeaderLine($key);
        }

        if (count($resultHeaders) > 0) {
            $this->setCurl(CURLOPT_HTTPHEADER, $resultHeaders);
        }
    }

    /**
     * Set a custom CURL option
     *
     * @param int $key
     * @param mixed $value
     * @throws InvalidArgumentException
     */
    protected function setCurl(int $key, mixed $value): void
    {
        if (!is_null($value)) {
            $this->curlOptions[$key] = $value;
        } else {
            unset($this->curlOptions[$key]);
        }
    }

    protected function getCurl($key): ?string
    {
        if (isset($this->curlOptions[$key])) {
            return $this->curlOptions[$key];
        }

        return null;
    }

    /**
     *
     */
    protected function clearRequestMethod(): void
    {
        $this->setCurl(CURLOPT_POST, null);
        $this->setCurl(CURLOPT_PUT, null);
        $this->setCurl(CURLOPT_CUSTOMREQUEST, null);
    }

    /**
     * Set the default curl options.
     * You can override this method to set up your own default options.
     * You can pass the options to the constructor also;
     */
    protected function defaultCurlOptions(): void
    {
        $curl_version = curl_version();
        $version = InstalledVersions::isInstalled('byjg/webrequest') ? InstalledVersions::getPrettyVersion('byjg/webrequest') : null;
        $this->setCurl(CURLOPT_CONNECTTIMEOUT, 30);
        $this->setCurl(CURLOPT_TIMEOUT, 30);
        $this->setCurl(CURLOPT_HEADER, true);
        $this->setCurl(CURLOPT_RETURNTRANSFER, true);
        $this->setCurl(CURLOPT_USERAGENT, "WebRequest/" . ($version ?? 'unknown') . " curl/" . $curl_version["version"] . " PHP/" . (phpversion() ?: 'unknown'));
        $this->setCurl(CURLOPT_FOLLOWLOCATION, true);
        $this->setCurl(CURLOPT_SSL_VERIFYHOST, 2);
        $this->setCurl(CURLOPT_SSL_VERIFYPEER, 1);

        foreach ($this->defaultCurlOptions as $key => $value) {
            $this->setCurl($key, $value);
        }
    }
}
