<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class MerchantOnboardingController extends Controller
{
    private const OTP_TTL_MINUTES = 10;

    private const OTP_RESEND_SECONDS = 60;

    private const OTP_MAX_ATTEMPTS = 5;

    public function welcome(Request $request): InertiaResponse
    {
        return Inertia::render('Central/Welcome', [
            'currencies' => config('plans.supported_currencies'),
            'baseDomain' => $this->resolveBaseDomain($request),
            'googleUser' => $request->session()->pull('google_onboarding'),
            'googleError' => $request->session()->pull('google_onboarding_error'),
        ]);
    }

    public function redirectToGoogle(Request $request): RedirectResponse
    {
        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');

        if (! filled($clientId) || ! filled($clientSecret)) {
            return redirect()->route('central.welcome')
                ->with('google_onboarding_error', 'تسجيل الدخول عبر Google غير مُفعّل بعد. أضف GOOGLE_CLIENT_ID وGOOGLE_CLIENT_SECRET في ملف .env.');
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);
        $request->session()->put('google_onboarding_draft', [
            'store_name' => trim((string) $request->query('store_name', '')),
            'subdomain' => strtolower(trim((string) $request->query('subdomain', ''))),
            'currency' => (string) $request->query('currency', 'EGP'),
        ]);

        $redirectUri = config('services.google.redirect') ?: route('central.google.callback');

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);

        return redirect()->away("https://accounts.google.com/o/oauth2/v2/auth?{$query}");
    }

    public function handleGoogleCallback(Request $request): RedirectResponse
    {
        $expectedState = (string) $request->session()->pull('google_oauth_state', '');
        $draft = (array) $request->session()->pull('google_onboarding_draft', []);

        if ($request->filled('error')) {
            return redirect()->route('central.welcome')
                ->with('google_onboarding', array_merge($draft, ['email' => '', 'name' => '']))
                ->with('google_onboarding_error', 'تم إلغاء تسجيل الدخول عبر Google.');
        }

        if ($expectedState === '' || ! hash_equals($expectedState, (string) $request->query('state', '')) || ! $request->filled('code')) {
            return redirect()->route('central.welcome')
                ->with('google_onboarding_error', 'تعذر التحقق من جلسة Google، حاول مرة أخرى.');
        }

        $redirectUri = config('services.google.redirect') ?: route('central.google.callback');

        try {
            $tokenResponse = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'code' => (string) $request->query('code'),
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);

            if (! $tokenResponse->successful() || ! $tokenResponse->json('access_token')) {
                return redirect()->route('central.welcome')
                    ->with('google_onboarding_error', 'تعذر إتمام الاتصال بـ Google، حاول مرة أخرى.');
            }

            $userResponse = Http::withToken((string) $tokenResponse->json('access_token'))
                ->get('https://www.googleapis.com/oauth2/v3/userinfo');

            $email = strtolower(trim((string) $userResponse->json('email', '')));
            $name = trim((string) $userResponse->json('name', ''));
            $emailVerified = (bool) $userResponse->json('email_verified', false);

            if (! $userResponse->successful() || $email === '') {
                return redirect()->route('central.welcome')
                    ->with('google_onboarding_error', 'تعذر قراءة البريد الإلكتروني من حساب Google.');
            }

            if ($emailVerified) {
                $request->session()->put('google_verified_email', $email);
            }

            $request->session()->put('google_onboarding', [
                'email' => $email,
                'name' => $name,
                'verified' => $emailVerified,
                'store_name' => (string) ($draft['store_name'] ?? ''),
                'subdomain' => (string) ($draft['subdomain'] ?? ''),
                'currency' => (string) ($draft['currency'] ?? 'EGP'),
            ]);

            return redirect()->route('central.welcome');
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('central.welcome')
                ->with('google_onboarding_error', 'حدث خطأ أثناء الاتصال بـ Google، حاول مرة أخرى.');
        }
    }

    public function checkSubdomain(Request $request): JsonResponse
    {
        $subdomain = strtolower(trim((string) $request->query('subdomain', '')));
        $baseDomain = $this->resolveBaseDomain($request);

        if ($subdomain === '' || strlen($subdomain) < 3 || strlen($subdomain) > 30) {
            return response()->json([
                'available' => false,
                'message' => 'يجب أن يتكون النطاق الفرعي من 3 إلى 30 حرفًا.',
                'full_domain' => "{$subdomain}.{$baseDomain}",
            ]);
        }

        if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9])$/', $subdomain)) {
            return response()->json([
                'available' => false,
                'message' => 'يُسمح فقط بالأحرف اللاتينية الصغيرة والأرقام والشرطة (-) في المنتصف.',
                'full_domain' => "{$subdomain}.{$baseDomain}",
            ]);
        }

        if (in_array($subdomain, config('plans.reserved_subdomains', []), true)) {
            return response()->json([
                'available' => false,
                'message' => 'هذا النطاق الفرعي محجوز للنظام.',
                'full_domain' => "{$subdomain}.{$baseDomain}",
            ]);
        }

        $fullDomain = "{$subdomain}.{$baseDomain}";
        $exists = Tenant::query()->where('id', $subdomain)->exists()
            || Domain::query()->where('domain', $fullDomain)->exists();

        return response()->json([
            'available' => ! $exists,
            'message' => $exists ? 'هذا النطاق مستخدم بالفعل، اختر اسمًا آخر.' : 'النطاق متاح!',
            'full_domain' => $fullDomain,
        ]);
    }

    /**
     * Step "OTP": validate the whole form, then email a 6-digit code.
     * Nothing is created until the code is confirmed in register().
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $this->normalize($request);
        $data = $request->validate(...$this->rules());

        $key = $this->otpKey($data['email']);
        $existing = Cache::get($key);

        if ($existing && time() - $existing['sent_at'] < self::OTP_RESEND_SECONDS) {
            return response()->json([
                'message' => 'انتظر قليلًا قبل طلب رمز جديد.',
                'retry_after' => self::OTP_RESEND_SECONDS - (time() - $existing['sent_at']),
            ], 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Cache::put($key, [
            'hash' => $this->hashOtp($code),
            'attempts' => 0,
            'sent_at' => time(),
        ], now()->addMinutes(self::OTP_TTL_MINUTES));

        Mail::raw(
            "رمز التحقق الخاص بك في UrcaShop هو: {$code}\nصالح لمدة ".self::OTP_TTL_MINUTES." دقائق. لا تشاركه مع أحد.",
            fn ($m) => $m->to($data['email'])->subject('رمز التحقق — UrcaShop'),
        );

        return response()->json([
            'sent' => true,
            'retry_after' => self::OTP_RESEND_SECONDS,
            // Local convenience only: the log mailer has no inbox to read.
            'dev_code' => app()->environment('local') && config('mail.default') === 'log' ? $code : null,
        ]);
    }

    public function register(Request $request): Response
    {
        $this->normalize($request);
        $googleVerified = strtolower(trim((string) $request->session()->get('google_verified_email', ''))) !== ''
            && hash_equals(
                strtolower(trim((string) $request->session()->get('google_verified_email', ''))),
                (string) $request->input('email', '')
            );

        $validated = $request->validate(...$this->rules(withOtp: ! $googleVerified));

        if (! $googleVerified) {
            $this->consumeOtp($validated['email'], $validated['otp']);
        }

        $baseDomain = $this->resolveBaseDomain($request);
        $fullDomain = "{$validated['subdomain']}.{$baseDomain}";

        if (Domain::query()->where('domain', $fullDomain)->exists()) {
            return back()->withErrors(['subdomain' => 'هذا النطاق مستخدم بالفعل.']);
        }

        $tenant = null;

        try {
            $tenant = Tenant::create([
                'id' => $validated['subdomain'],
                'name' => $validated['store_name'],
                'plan' => 'free',
                'status' => 'active',
            ]);

            $tenant->domains()->create([
                'domain' => $fullDomain,
            ]);

            $ownerId = null;

            $tenant->run(function () use ($validated, &$ownerId) {
                $owner = User::create([
                    'name' => $validated['owner_name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'role' => 'owner',
                ]);

                StoreSetting::create([
                    'store_name' => $validated['store_name'],
                    'contact_email' => $validated['email'],
                    'currency' => $validated['currency'],
                    'locale' => 'ar',
                    'timezone' => 'Africa/Cairo',
                    'primary_color' => '#00aeef',
                    'onboarding_completed' => false,
                ]);

                $ownerId = (string) $owner->id;
            });

            $request->session()->forget('google_verified_email');

            $token = tenancy()->impersonate($tenant, $ownerId, '/dashboard');

            $scheme = $request->getScheme();
            $port = $request->getPort();
            $portSuffix = ($port && ! in_array($port, [80, 443], true)) ? ":{$port}" : '';

            return Inertia::location("{$scheme}://{$fullDomain}{$portSuffix}/impersonate/{$token->token}");
        } catch (Throwable $e) {
            if ($tenant) {
                try {
                    $tenant->delete();
                } catch (Throwable) {
                    // Ignore cleanup error
                }
            }

            report($e);

            return back()->withErrors([
                'subdomain' => 'تعذر إنشاء المتجر حاليًا، يرجى المحاولة مرة أخرى.',
            ]);
        }
    }

    private function normalize(Request $request): void
    {
        $request->merge([
            'subdomain' => strtolower(trim((string) $request->input('subdomain', ''))),
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function rules(bool $withOtp = false): array
    {
        $rules = [
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'store_name' => ['required', 'string', 'max:120'],
            'subdomain' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9])$/',
                Rule::notIn(config('plans.reserved_subdomains', [])),
                'unique:tenants,id',
            ],
            'currency' => ['required', Rule::in(array_keys(config('plans.supported_currencies', ['EGP' => 'EGP'])))],
        ];

        if ($withOtp) {
            $rules['otp'] = ['required', 'digits:6'];
        }

        return [$rules, [
            'subdomain.regex' => 'يُسمح فقط بالأحرف الإنجليزية الصغيرة والأرقام والشرطة (-).',
            'subdomain.not_in' => 'هذا النطاق الفرعي محجوز للنظام.',
            'subdomain.unique' => 'هذا النطاق الفرعي محجوز بالفعل.',
            'password.min' => 'كلمة المرور يجب ألا تقل عن 8 أحرف.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
            'otp.required' => 'أدخل رمز التحقق.',
            'otp.digits' => 'الرمز مكوّن من 6 أرقام.',
        ]];
    }

    /**
     * Keyed by email only (not by session): the 5-guess limit and the resend
     * cooldown then hold per address, so opening fresh sessions can't reset them.
     */
    private function otpKey(string $email): string
    {
        return 'register-otp:'.sha1($email);
    }

    private function hashOtp(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    /** One-time: a correct code is deleted, 5 wrong guesses burn it. */
    private function consumeOtp(string $email, string $code): void
    {
        $key = $this->otpKey($email);
        $record = Cache::get($key);

        if (! $record) {
            throw ValidationException::withMessages(['otp' => 'انتهت صلاحية الرمز، اطلب رمزًا جديدًا.']);
        }

        if ($record['attempts'] >= self::OTP_MAX_ATTEMPTS) {
            Cache::forget($key);
            throw ValidationException::withMessages(['otp' => 'محاولات كثيرة، اطلب رمزًا جديدًا.']);
        }

        if (! hash_equals($record['hash'], $this->hashOtp($code))) {
            $record['attempts']++;
            Cache::put($key, $record, now()->addMinutes(self::OTP_TTL_MINUTES));
            throw ValidationException::withMessages(['otp' => 'الرمز غير صحيح.']);
        }

        Cache::forget($key);
    }

    private function resolveBaseDomain(Request $request): string
    {
        $host = $request->getHost();

        return $host === '127.0.0.1' ? 'localhost' : $host;
    }
}


