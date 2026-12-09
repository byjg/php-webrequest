---
sidebar_position: 2
title: HTTP Client (PSR-18)
description: PSR-18 compliant HTTP client implementation
---

# HTTP Client (PSR-18)

:::info PSR-18 Compliance
The `HttpClient` class fully implements **[PSR-18: HTTP Client Interface](https://www.php-fig.org/psr/psr-18/)**, providing a standardized way to send PSR-7 requests and receive PSR-7 responses.
:::

The `HttpClient` class is the core component for sending HTTP requests. It implements the [PSR-18 HTTP Client Interface](https://www.php-fig.org/psr/psr-18/), providing a standardized way to send PSR-7 requests and receive PSR-7 responses.

## Features

- PSR-18 compliant HTTP client
- Built on top of PHP's cURL extension
- Highly customizable with cURL options
- Support for proxies
- SSL verification control
- Redirect following control

## Basic Usage

```php
<?php
// Create a request
$uri = \ByJG\Util\Uri::getInstance('http://www.example.com/page');
$request = \ByJG\WebRequest\Psr7\Request::getInstance($uri);

// Get an instance of the HTTP client
$client = \ByJG\WebRequest\HttpClient::getInstance();

// Send the request
$response = $client->sendRequest($request);

// Process the response
$statusCode = $response->getStatusCode();
$body = $response->getBody()->getContents();
```

## Customization Options

### Disabling Redirect Following

By default, the client follows HTTP redirects (`CURLOPT_FOLLOWLOCATION`). You can disable this behavior:

```php
<?php
$client = \ByJG\WebRequest\HttpClient::getInstance()
    ->withNoFollowRedirect();
```

### Disabling SSL Verification

:::warning Security Warning
Only disable SSL verification for development purposes or when working with self-signed certificates. Never use this in production environments.
:::

```php
<?php
$client = \ByJG\WebRequest\HttpClient::getInstance()
    ->withNoSSLVerification();
```

### Using a Proxy

You can route requests through a proxy:

```php
<?php
$proxyUri = \ByJG\Util\Uri::getInstance('http://proxy.example.com:8080');
$client = \ByJG\WebRequest\HttpClient::getInstance()
    ->withProxy($proxyUri);
```

Proxy credentials go in the URI (`http://user:pass@proxy.example.com:8080`). The same applies to the request URI
for HTTP basic authentication. Both are sent to curl as the plain user and password
(`CURLOPT_USERNAME`/`CURLOPT_PASSWORD`, `CURLOPT_PROXYUSERNAME`/`CURLOPT_PROXYPASSWORD`), so special characters
work: percent-encode them in a URI string, or pass them as they are to `withUserInfo()`.

### User-Agent

By default, the client sends `User-Agent: WebRequest/<version> curl/<version> PHP/<version>`, where the first
version is the installed `byjg/webrequest` version, as Composer reports it (`Composer\InstalledVersions`), for
example `WebRequest/7.0.0`, or `WebRequest/7.0.x-dev` on a development branch. It is `unknown` when Composer does
not know the package. To send your own, set a `User-Agent` header on the request or the cURL option:

```php
<?php
$client = \ByJG\WebRequest\HttpClient::getInstance()
    ->withCurlOption(CURLOPT_USERAGENT, 'MyApp/1.0');
```

### Custom cURL Options

You can set any arbitrary cURL option:

```php
<?php
$client = \ByJG\WebRequest\HttpClient::getInstance()
    ->withCurlOption(CURLOPT_TIMEOUT, 60)         // 60 second timeout
    ->withCurlOption(CURLOPT_CONNECTTIMEOUT, 30); // 30 second connection timeout
```

You can also remove previously set cURL options:

```php
<?php
$client = $client->withoutCurlOption(CURLOPT_TIMEOUT);
```

## Method Chaining

All customization methods return the client instance, allowing for method chaining:

```php
<?php
$client = \ByJG\WebRequest\HttpClient::getInstance()
    ->withNoFollowRedirect()
    ->withNoSSLVerification()
    ->withCurlOption(CURLOPT_TIMEOUT, 60);
``` 