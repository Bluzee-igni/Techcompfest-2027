<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API Documentation - Skin-Aware Fashion Assistant</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui.css">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #fafafa;
            color: #333;
        }
        .header-bar {
            background: #0f172a;
            color: #ffffff;
            padding: 14px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .header-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .header-title {
            font-size: 1.15rem;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: #f8fafc;
        }
        .header-badge {
            font-size: 0.72rem;
            font-weight: 600;
            background: #10b981;
            color: #ffffff;
            padding: 2px 8px;
            border-radius: 9999px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .header-links {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .header-link {
            color: #94a3b8;
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 500;
            transition: color 0.15s ease;
        }
        .header-link:hover {
            color: #f1f5f9;
        }
        .header-link-primary {
            background: #3b82f6;
            color: #ffffff;
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.15s ease;
        }
        .header-link-primary:hover {
            background: #2563eb;
        }
        #swagger-ui {
            max-width: 1280px;
            margin: 0 auto;
            padding: 20px 16px 60px 16px;
        }
        /* Custom tweaks to modernize Swagger UI */
        .swagger-ui .topbar {
            display: none;
        }
        .swagger-ui .info {
            margin: 20px 0 30px 0;
        }
        .swagger-ui .info .title {
            font-size: 28px;
            color: #0f172a;
        }
        .swagger-ui .scheme-container {
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(0,0,0,0.06);
            border-radius: 8px;
            padding: 15px 20px;
            margin-bottom: 25px;
        }
    </style>
</head>
<body>
    <header class="header-bar">
        <div class="header-left">
            <span class="header-title">Skin-Aware Fashion Assistant</span>
            <span class="header-badge">OpenAPI 3.0</span>
        </div>
        <nav class="header-links">
            <a href="/openapi.yaml" target="_blank" class="header-link">📄 Download openapi.yaml</a>
            <a href="/" class="header-link-primary">Buka Aplikasi &rarr;</a>
        </nav>
    </header>

    <div id="swagger-ui"></div>

    <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-standalone-preset.js"></script>
    <script>
        window.onload = function() {
            window.ui = SwaggerUIBundle({
                url: "/openapi.yaml",
                dom_id: '#swagger-ui',
                deepLinking: true,
                presets: [
                    SwaggerUIBundle.presets.apis,
                    SwaggerUIStandalonePreset
                ],
                plugins: [
                    SwaggerUIBundle.plugins.DownloadUrl
                ],
                layout: "BaseLayout",
                defaultModelsExpandDepth: 1,
                defaultModelExpandDepth: 1,
                docExpansion: "list",
                filter: true,
                showExtensions: true,
                showCommonExtensions: true,
                persistAuthorization: true,
                requestInterceptor: function(request) {
                    request.credentials = 'include';
                    request.headers = request.headers || {};
                    request.headers['Accept'] = 'application/json';

                    var getCookie = function(name) {
                        var match = document.cookie.match(new RegExp('(^|;\\s*)(' + name + ')=([^;]*)'));
                        return match ? decodeURIComponent(match[3]) : null;
                    };

                    var xsrfToken = getCookie('XSRF-TOKEN');
                    if (xsrfToken) {
                        request.headers['X-XSRF-TOKEN'] = xsrfToken;
                    }

                    return request;
                }
            });
        };
    </script>
</body>
</html>
