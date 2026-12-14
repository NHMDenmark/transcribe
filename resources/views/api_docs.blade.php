<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>API — {{ config('app.name') }}</title>
    {{-- Swagger UI, one version, checked against its hash --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.36.0/swagger-ui.css"
          integrity="sha256-frn1oSXkvJs/C3GGm2bRo9fFAfly9T1E75HCrmxb2l4=" crossorigin="anonymous">
</head>
<body style="margin: 0">
    <p style="margin: 0; padding: .75rem 1rem; font-family: sans-serif; font-size: .9rem">
        <a href="{{ url('/') }}">{{ config('app.name') }}</a> · <a href="{{ url('api-keys') }}">API keys</a> (administrators)
    </p>
    <div id="swagger"></div>
    <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.36.0/swagger-ui-bundle.js"
            integrity="sha256-sWTFoiU15A2uCMACcWdKZ+Q37BlQmMVfzt+P+sesPIg=" crossorigin="anonymous"></script>
    <script>
        SwaggerUIBundle({
            url: @json(url('api/v1/openapi.json')),
            dom_id: '#swagger',
            validatorUrl: null, // do not send the address of this installation to an outside validator
        });
    </script>
</body>
</html>
