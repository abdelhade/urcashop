<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Services\Integrations\IntegrationException;
use App\Services\Integrations\UrcaClient;
use App\Services\Integrations\UrcaSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** "مزامنة" on the products page: connect to an external program and pull its items. */
class IntegrationController extends Controller
{
    public const PROGRAMS = ['urca' => 'يوركا'];

    /** Connection settings safe to send to the browser (never the password). */
    public static function publicSettings(): array
    {
        $saved = StoreSetting::current()->integrations ?? [];
        $result = [];

        foreach (array_keys(self::PROGRAMS) as $program) {
            $config = $saved[$program] ?? [];
            $result[$program] = [
                'url' => $config['url'] ?? '',
                'username' => $config['username'] ?? '',
                'has_password' => filled($config['password'] ?? null),
                'store_id' => $config['store_id'] ?? null,
                'store_name' => $config['store_name'] ?? null,
                'last_synced_at' => $config['last_synced_at'] ?? null,
            ];
        }

        return $result;
    }

    public function stores(Request $request, string $program): JsonResponse
    {
        $config = $this->credentials($request, $program);

        try {
            $client = new UrcaClient($config['url']);
            $login = $client->login($config['username'], $config['password']);
            $client->logout($login['token']);
        } catch (IntegrationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->save($program, $config);

        return response()->json(['stores' => $login['stores']]);
    }

    public function sync(Request $request, string $program, UrcaSyncService $sync): JsonResponse
    {
        $config = $this->credentials($request, $program) + $request->validate([
            'store_id' => ['required', 'integer', 'min:1'],
            'store_name' => ['nullable', 'string', 'max:190'],
        ], ['store_id.required' => 'اختر المخزن أولًا.']);

        @set_time_limit(600);

        try {
            $summary = $sync->sync($config, $request->user()?->id);
        } catch (IntegrationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->save($program, $config + ['last_synced_at' => now()->toIso8601String()]);

        return response()->json(['summary' => $summary]);
    }

    /** @return array{url: string, username: string, password: string} */
    private function credentials(Request $request, string $program): array
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
        ], [
            'url.required' => 'اكتب رابط البرنامج.',
            'username.required' => 'اكتب اسم المستخدم.',
        ]);

        try {
            $url = UrcaClient::normalizeUrl($validated['url']);
        } catch (IntegrationException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        $username = trim($validated['username']);
        $password = $validated['password'] ?? null;

        if (blank($password)) {
            // The saved password only goes back to the ERP and account it was saved for.
            $saved = StoreSetting::current()->integrations[$program] ?? [];
            $sameAccount = ($saved['url'] ?? null) === $url && ($saved['username'] ?? null) === $username;
            $password = $sameAccount ? ($saved['password'] ?? null) : null;
        }

        if (blank($password)) {
            throw ValidationException::withMessages(['password' => 'اكتب كلمة المرور.']);
        }

        return ['url' => $url, 'username' => $username, 'password' => $password];
    }

    private function save(string $program, array $config): void
    {
        $settings = StoreSetting::current();
        $all = $settings->integrations ?? [];
        $all[$program] = array_merge($all[$program] ?? [], $config);
        $settings->update(['integrations' => $all]);
    }
}
