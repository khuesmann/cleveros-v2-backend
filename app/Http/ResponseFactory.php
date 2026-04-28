<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\ResponseFactory as BaseResponseFactory;

class ResponseFactory extends BaseResponseFactory
{
    /**
     * Override JSON responses to preserve zero-fraction floats (e.g. 50.0 stays 50.0).
     */
    public function json($data = [], $status = 200, array $headers = [], $options = 0): JsonResponse
    {
        return new JsonResponse($data, $status, $headers, $options | JSON_PRESERVE_ZERO_FRACTION);
    }
}
