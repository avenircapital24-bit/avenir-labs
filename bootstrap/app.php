<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request) {
            $request->session()->flash('error', 'Silakan masuk ke akun Anda terlebih dahulu untuk mengakses halaman ini.');

            // Pengalihan ini jalan sebelum CaptureUtmAttribution dan sebelum ada halaman yang memuat GA4, jadi UTM dititipkan di alamat login
            return route('login', \App\Http\Middleware\CaptureUtmAttribution::parameterUtm($request));
        });

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\CheckMaintenanceMode::class,
            \App\Http\Middleware\TrackWebsiteTraffic::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\CaptureUtmAttribution::class,

        ]);

        $middleware->validateCsrfTokens(except: [
            'admin/emitens/generate-ai',
            '/admin/emitens/generate-ai',
            'api/mcp/*',
            '/api/mcp/*',
            'api/mcp',
            '/api/mcp',
            'oauth/*',
            '/oauth/*',
            '.well-known/*',
            '/.well-known/*',
            'email/unsubscribe',
            '/email/unsubscribe',
        ]);

        // Sebelum pembatas laju, supaya yang bukan admin tidak melihat tandanya di jawaban 404
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\ThrottleRequests::class, \App\Http\Middleware\BukaMyAvenir::class);

        $middleware->alias([
            'premium' => \App\Http\Middleware\EnsureUserIsPremium::class,
            'verified_mitra' => \App\Http\Middleware\EnsureVerifiedMitra::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['openrouter_api_key']);
        // Alamat yang dipanggil dari dashboard dan editor admin, dan dari workspace mitra. Penolakannya harus sampai sebagai JSON supaya pesannya bisa ditampilkan.
        $cms = fn (Request $request) => $request->is('admin/cms/*', 'admin/articles/upload-*', 'mitra/cms/*');

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('.well-known/*') || $request->is('admin/emitens/generate-ai') || $cms($request),
        );
        // Token yang tidak cocok diperiksa sebelum halamannya, jadi untuk yang bukan admin jawabannya disamakan jadi 404
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && $request->is(...\App\Http\Middleware\BukaMyAvenir::ALAMAT) && ! \App\Http\Middleware\BukaMyAvenir::terbuka($request->user())) {
                return app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException);
            }
        });
        // Handle PostTooLargeException globally
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, Request $request) use ($cms) {
            if ($cms($request)) {
                return response()->json(['message' => 'File atau isinya terlalu besar buat server.'], 413);
            }

            return redirect()->back()->withErrors([
                'portfolio_pdf' => 'Ukuran file atau data yang dikirim terlalu besar. Maksimal 2MB.',
                'error' => 'Ukuran file atau form data terlalu besar.'
            ]);
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) use ($cms) {
            if ($cms($request)) {
                if ($response->getStatusCode() === 500 && $response instanceof \Illuminate\Http\JsonResponse && rescue(fn () => $request->user()?->hasRole('admin'), false, false)) {
                    $jejak = collect([['file' => $exception->getFile(), 'line' => $exception->getLine()], ...$exception->getTrace()])
                        ->first(fn ($x) => str_starts_with($x['file'] ?? '', app_path()));
                    $response->setData((array) $response->getData(true) + ['kode' => $jejak ? basename($jejak['file'], '.php').'-'.$jejak['line'] : class_basename($exception)]);
                }

                return $response;
            }
            if ($response->getStatusCode() === 503) {
                return \Inertia\Inertia::render('V2/Error', ['status' => 503])
                    ->toResponse($request)
                    ->setStatusCode(503);
            }
            
            // For other HTTP errors, only render in production/staging to allow local debug stacktraces
            if (! app()->environment(['local', 'testing']) && in_array($response->getStatusCode(), [500, 404, 403])) {
                return \Inertia\Inertia::render('V2/Error', ['status' => $response->getStatusCode()])
                    ->toResponse($request)
                    ->setStatusCode($response->getStatusCode());
            }


            // Always render 404 and 403 locally too, because they are user-facing errors
            if (app()->environment(['local']) && in_array($response->getStatusCode(), [404, 403])) {
                return \Inertia\Inertia::render('V2/Error', ['status' => $response->getStatusCode()])
                    ->toResponse($request)
                    ->setStatusCode($response->getStatusCode());
            }

            return $response;
        });
    })->create();
