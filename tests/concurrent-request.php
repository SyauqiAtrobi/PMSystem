<?php

/**
 * Proses pekerja untuk ConcurrencyAcceptanceTest: satu permintaan HTTP lewat kernel aplikasi.
 * Permintaan dibaca sebagai JSON dari stdin; hasilnya ditulis sebagai JSON ke stdout.
 */

use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

if (config('database.connections.'.config('database.default').'.database') !== 'pmsystem_test') {
    fwrite(STDERR, 'Pekerja hanya boleh memakai pmsystem_test.');
    exit(1);
}

$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

$app['auth']->guard()->setUser(User::query()->findOrFail($input['user_id']));

$response = $app->make(HttpKernel::class)->handle(Request::create(
    $input['url'],
    $input['method'],
    server: [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SUBMISSION_TOKEN' => $input['token'],
    ],
    content: json_encode($input['data']),
));

echo json_encode(['pid' => getmypid(), 'status' => $response->getStatusCode(), 'body' => $response->getContent()]);
