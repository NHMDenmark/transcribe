<?php

namespace App\Http\Controllers;

/**
 * The OpenAPI description of the API (docs/openapi.json) and a Swagger UI page to read it and try it. Both are open:
 * they describe the requests and hold no data, and every request itself needs a key.
 */
class ApiDocsController extends Controller
{
    public function page()
    {
        return view('api_docs');
    }

    public function spec()
    {
        // objects stay objects: an empty {} must not turn into []
        $spec = json_decode((string) file_get_contents(base_path('docs/openapi.json')), false, 512, JSON_THROW_ON_ERROR);
        $spec->servers = [['url' => url('api/v1')]];   // this installation, also in a subfolder

        return response()->json($spec, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
