<?php

namespace Tests\Feature;

use App\Guard\Server;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

/**
 * A new email password must never be on a command line: every account on the server can read
 * every process's command line, so another site's code could catch it while it runs.
 */
class PasswordOffCommandLineTest extends TestCase
{
    private const PASSWORD = 'Brand-New-Pass-4821';

    public function test_root_hands_the_password_to_whm_on_standard_input(): void
    {
        Process::fake(['*' => Process::result(json_encode(['metadata' => ['result' => 1], 'data' => ['uapi' => ['status' => 1]]]))]);

        (new Server)->setPassword('exampleco', 'ada@example-co.test', self::PASSWORD);

        Process::assertRan(fn ($process) => $process->command === ['whmapi1', '--input=json', '--output=json', 'uapi_cpanel']
            && json_decode($process->input, true) === ['cpanel.user' => 'exampleco', 'cpanel.module' => 'Email', 'cpanel.function' => 'passwd_pop', 'email' => 'ada', 'domain' => 'example-co.test', 'password' => self::PASSWORD]);
        Process::assertDidntRun(fn ($process) => str_contains(implode(' ', (array) $process->command), self::PASSWORD));
    }

    public function test_cpanel_refusing_the_password_is_reported_with_its_reason(): void
    {
        Process::fake(['*' => Process::result(json_encode(['metadata' => ['result' => 1], 'data' => ['uapi' => ['status' => 0, 'errors' => ['The password is too weak.']]]]))]);

        $this->expectExceptionMessage('too weak');
        (new Server)->setPassword('exampleco', 'ada@example-co.test', self::PASSWORD);
    }

    public function test_lite_sends_it_over_the_local_connection_with_a_token_revoked_afterwards(): void
    {
        config(['guard.edition' => 'lite']);
        Process::fake(['*' => Process::result(json_encode(['result' => ['status' => 1, 'data' => ['token' => 'TKN123']]]))]);
        Http::fake(['https://127.0.0.1:2083/*' => Http::response(['status' => 1, 'data' => null, 'errors' => null])]);

        (new Server)->setPassword('exampleco', 'ada@example-co.test', self::PASSWORD);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://127.0.0.1:2083/execute/Email/passwd_pop'
            && str_ends_with($request->header('Authorization')[0], ':TKN123')
            && $request['password'] === self::PASSWORD && $request['email'] === 'ada');
        Process::assertRan(fn ($process) => array_slice((array) $process->command, 0, 4) === ['uapi', '--output=json', 'Tokens', 'revoke']);
        Process::assertDidntRun(fn ($process) => str_contains(implode(' ', (array) $process->command), self::PASSWORD));
    }

    public function test_lite_revokes_the_token_even_when_cpanel_refuses_the_change(): void
    {
        config(['guard.edition' => 'lite']);
        Process::fake(['*' => Process::result(json_encode(['result' => ['status' => 1, 'data' => ['token' => 'TKN123']]]))]);
        Http::fake(['https://127.0.0.1:2083/*' => Http::response(['status' => 0, 'errors' => ['The password is too weak.']])]);

        try {
            (new Server)->setPassword('exampleco', 'ada@example-co.test', self::PASSWORD);
            $this->fail('A refused change must be reported.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('too weak', $e->getMessage());
        }
        Process::assertRan(fn ($process) => array_slice((array) $process->command, 0, 4) === ['uapi', '--output=json', 'Tokens', 'revoke']);
    }
}
