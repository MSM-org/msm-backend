<?php

namespace App\Http\Traits;

trait ApiResponse
{
    public function successResponse($data = [], $message = 'success', $status = 200)
    {
        $response = [
            'data' => $data,
            'message' => $message,
        ];
        return response()->json($response, $status);
    }

    public function unAuthorizedResponse($message = 'un authorized', $status = 401)
    {
        $response = [
            'message' => $message,
        ];
        return response()->json($response, $status);
    }

    public function failedResponse($data = [], $message = 'Failed operation', $status = 400)
    {
        $response = [
            'data' => $data,
            'message' => $message,
        ];
        return response()->json($response, $status);
    }
}
