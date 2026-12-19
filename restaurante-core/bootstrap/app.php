<?php

use App\Http\Middleware\EnsureActiveSession;
use App\Http\Middleware\RestrictCustomerNetwork;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

// Never include function arguments (which may contain credentials) in exception traces.
ini_set('zend.exception_ignore_args', '1');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['active.session' => EnsureActiveSession::class]);
        // MVL-D: an HTTPS reverse proxy on the server itself passes the phone's address and scheme.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->append(RestrictCustomerNetwork::class);
        $middleware->trimStrings(except: ['manager_password', 'terminal_secret', 'display_secret', 'tv_secret']);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'secret', 'manager_password', 'terminal_secret', 'display_secret', 'tv_secret']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson() || $request->is('device/*'));
        // DEV-B: a file above PHP's post_max_size never reaches the controller; say so on the library page.
        $exceptions->render(fn (PostTooLargeException $e, Request $request) => $request->is('adm/tvs/conteudos')
            ? redirect()->route('adm.tvs.media')->withErrors(['file' => 'O ficheiro é maior do que o PHP do servidor aceita (post_max_size). Reduza o ficheiro ou aumente o limite no php.ini.'])
            : null);
    })->create();
