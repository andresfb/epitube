<?php

declare(strict_types=1);

namespace Modules\JellyfinApi\Services;

use Exception;
use Modules\JellyfinApi\Traits\JellyfinRequest;

final class JellyfinService
{
    use JellyfinRequest;

    /**
     * @throws Exception
     */
    public function __construct(array $config = [])
    {
        // Setting Jellyfin API Credentials
        $this->setConfig($config);

        $this->httpBodyParam = 'form_params';

        $this->setRequestHeader('Accept', 'application/json');
        $this->setRequestHeader('Content-Type', 'application/json');
    }

    private function setOptions(array $credentials): void
    {
        // Setting API Endpoint
        $this->config['server_api_url'] = $credentials['server_url'];
    }
}
