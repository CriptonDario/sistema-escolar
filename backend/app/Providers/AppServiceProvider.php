<?php

namespace App\Providers;

use App\Models\Alumno;
use App\Models\Personal;
use App\Models\User;
use App\Services\Push\FirebasePush;
use App\Services\Push\PushGateway;
use App\Services\Push\SinPush;
use App\Support\Ajustes;
use App\Support\Marca;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una sola lectura de la tabla `ajustes` por petición.
        $this->app->scoped(Ajustes::class);
        $this->app->scoped(Marca::class, fn ($app) => Marca::desde($app->make(Ajustes::class)));

        // Con Firebase configurado se envía push; sin él, el sistema funciona
        // igual y los mensajes quedan en la bandeja de la app.
        $this->app->singleton(PushGateway::class, fn () => FirebasePush::desdeArchivo(config('colegio.push.credenciales_fcm')) ?? new SinPush);
    }

    public function boot(): void
    {
        $proxies = config('colegio.proxies');

        if (is_string($proxies) && $proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // En las columnas polimórficas se guarda un alias corto y estable, no
        // el nombre de la clase: renombrar una clase no rompe los datos.
        Relation::enforceMorphMap([
            'alumno' => Alumno::class,
            'personal' => Personal::class,
            'user' => User::class,
        ]);

        // Tope de peticiones a la API: por sesión de la app (cada teléfono tiene el
        // suyo) o, sin sesión, por dirección. Frena abusos sin estorbar el uso normal.
        // Un token inventado no abre un tope nuevo: solo cuenta si es de un usuario real.
        RateLimiter::for('api', function (Request $request) {
            $usuario = $request->user('sanctum');

            if ($usuario === null) {
                return Limit::perMinute(60)->by('ip:'.$request->ip());
            }

            // Cada sesión (token) de la app tiene su tope: dos tablets con la
            // misma cuenta en la puerta no se frenan entre sí.
            $token = $usuario->currentAccessToken();
            $sesion = $token instanceof PersonalAccessToken ? 'token:'.$token->getKey() : 'user:'.$usuario->getAuthIdentifier();

            return Limit::perMinute(240)->by($sesion);
        });

        // Nombre, logo y color del colegio, disponibles en todas las pantallas.
        View::composer('*', fn ($vista) => $vista->with('marca', $this->app->make(Marca::class)));

        // MySQL busca sin distinguir tildes ni mayúsculas; SQLite no. Se iguala
        // para que "perez" encuentre a "Pérez" también en desarrollo y en la demo.
        $igualarBusqueda = function (Connection $conexion): void {
            if ($conexion->getDriverName() === 'sqlite') {
                $conexion->getPdo()->sqliteCreateFunction('like', self::parecido(...), 2);
            }
        };
        // Las que ya se abrieron al arrancar, y las que se abran después.
        array_map($igualarBusqueda, DB::getConnections());
        Event::listen(fn (ConnectionEstablished $evento) => $igualarBusqueda($evento->connection));

        // Fuera de producción, los descuidos de Eloquent (consultas N+1,
        // atributos inexistentes) fallan en vez de pasar en silencio.
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    /** LIKE de SQLite sin tildes ni mayúsculas, con "\" como escape (igual que MySQL). */
    private static function parecido(?string $patron, ?string $valor): ?int
    {
        if ($patron === null || $valor === null) {
            return null;
        }

        $regla = '';
        $letras = mb_str_split(mb_strtolower(Str::ascii($patron)));
        for ($i = 0; $i < count($letras); $i++) {
            $regla .= match (true) {
                $letras[$i] === '\\' && isset($letras[$i + 1]) => preg_quote($letras[++$i], '/'),
                $letras[$i] === '%' => '.*',
                $letras[$i] === '_' => '.',
                default => preg_quote($letras[$i], '/'),
            };
        }

        return preg_match('/^'.$regla.'$/su', mb_strtolower(Str::ascii($valor)));
    }
}
