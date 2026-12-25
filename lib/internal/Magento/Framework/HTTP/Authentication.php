<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\HTTP;

/**
 * Library for working with HTTP authentication
 */
class Authentication
{
    /**
     * Request object
     *
     * @var \Magento\Framework\App\RequestInterface
     */
    protected $request;

    /**
     * Response object
     *
     * @var \Magento\Framework\App\ResponseInterface
     */
    protected $response;

    /**
     * @param \Magento\Framework\App\RequestInterface $httpRequest
     * @param \Magento\Framework\App\ResponseInterface $httpResponse
     */
    public function __construct(
        \Magento\Framework\App\RequestInterface $httpRequest,
        \Magento\Framework\App\ResponseInterface $httpResponse
    ) {
        $this->request = $httpRequest;
        $this->response = $httpResponse;
    }

    /**
     * Extract "login" and "password" credentials from HTTP-request
     *
     * Returns plain array with 2 items: login and password respectively
     *
     * @return array
     */
    public function getCredentials()
    {
        $server = $this->request->getServerValue();

        if (isset($server['PHP_AUTH_USER'], $server['PHP_AUTH_PW'])) {
            return [$server['PHP_AUTH_USER'], $server['PHP_AUTH_PW']];
        }

        $auth = $server['HTTP_AUTHORIZATION'] ?? '';
        if (empty($auth)) {
            foreach ($server as $key => $value) {
                if (substr($key, -18) === 'HTTP_AUTHORIZATION' && !empty($value)) {
                    $auth = $value;
                    break;
                }
            }
        }

        /**
         * IIS Note: for HTTP authentication to work with IIS,
         * the PHP directive cgi.rfc2616_headers must be set to 0 (the default value).
         */
        $auth = $auth ?: ($server['Authorization'] ?? '');

        if (stripos($auth, 'Basic ') !== 0) {
            return ['', ''];
        }

        $decoded = base64_decode(trim(substr($auth, 6)), true);
        if ($decoded === false) {
            return ['', ''];
        }

        return explode(':', $decoded, 2) + ['', ''];
    }

    /**
     * Set "auth failed" headers to the specified response object
     *
     * @param string $realm
     * @return void
     */
    public function setAuthenticationFailed($realm)
    {
        $this->response->setStatusHeader(401, '1.1', 'Unauthorized');
        $this->response->setHeader(
            'WWW-Authenticate',
            'Basic realm="' . $realm . '"'
        )->setBody(
            '<h1>401 Unauthorized</h1>'
        );
    }
}
