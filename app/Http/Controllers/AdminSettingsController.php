<?php

namespace App\Http\Controllers;

use App\Services\Brokers\AngelHistory;
use App\Services\Brokers\BrokerManager;
use App\Services\Settings\SystemSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Admin > System Settings: the groups of .env values listed in config/settings.php, edited from the
 * browser and stored in the `setting_groups` and `settings` tables.
 */
class AdminSettingsController extends Controller
{
    public function __construct(private readonly SystemSettings $settings) {}

    public function index(Request $request, AngelHistory $history): View
    {
        $groups = $this->settings->groups();
        $active = array_key_exists((string) $request->query('group'), $groups) ? (string) $request->query('group') : array_key_first($groups);

        return view('admin.settings.index', [
            'groups' => $groups,
            'angelSource' => $active === 'brokers' ? $history->provider()->credentialSource() : null,
            'canCheckAngel' => $active === 'brokers' && $history->enabled(),
            'active' => $active,
            'group' => $groups[$active],
            'state' => $this->settings->formState($active),
            'uploadPieceBytes' => $active === 'imports' ? DataImportController::chunkBytes() : null,
        ]);
    }

    public function update(Request $request, string $group, BrokerManager $brokers): RedirectResponse
    {
        $definition = $this->definition($group);
        $validated = $request->validate($this->rules($definition['fields']) + [
            'clear' => ['nullable', 'array'],
            'clear.*' => ['string', Rule::in(array_keys($definition['fields']))],
        ]);

        $this->settings->save($group, $validated, $validated['clear'] ?? [], $request->user());
        if ($group === 'brokers') {
            $brokers->forgetProviders();
        }

        return redirect()->route('admin.settings.index', ['group' => $group])->with('success', $definition['name'].' saved. The new values are used from the next page load.');
    }

    public function importEnv(Request $request): RedirectResponse
    {
        $copied = $this->settings->importFromEnv($request->user());

        return back()->with('success', $copied === 0 ? 'Nothing to copy: every value from .env is already saved here (or empty).' : "Copied {$copied} values from .env into the database.");
    }

    public function testMail(Request $request): RedirectResponse
    {
        $address = $request->user()->email;
        try {
            Mail::raw('This is a test email from InvestingIQ System Settings. If you can read it, sending email works.', function ($message) use ($address): void {
                $message->to($address)->subject('InvestingIQ test email');
            });
        } catch (Throwable $exception) {
            Log::warning('Settings test email failed', ['error' => $exception->getMessage()]);

            return back()->with('error', 'The test email could not be sent: '.mb_substr($exception->getMessage(), 0, 200));
        }

        return back()->with('success', config('mail.default') === 'log'
            ? 'Sending method is "Log only", so the test email was written to the log file, not sent.'
            : "Test email sent to {$address}. Check the inbox (and Spam).");
    }

    /**
     * @return array{name: string, description: string, fields: array<string, array<string, mixed>>}
     */
    private function definition(string $group): array
    {
        abort_unless(array_key_exists($group, $this->settings->groups()), 404);

        return $this->settings->group($group);
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, array<int, mixed>>
     */
    private function rules(array $fields): array
    {
        $rules = [];
        foreach ($fields as $key => $field) {
            $rules[$key] = match ($field['type']) {
                'email' => ['nullable', 'email:rfc', 'max:255'],
                'number' => ['nullable', 'integer', 'min:'.($field['min'] ?? 1), 'max:'.($field['max'] ?? 65535)],
                'url' => ['nullable', 'url', 'max:500'],
                'date' => ['nullable', 'date'],
                'select' => ['nullable', Rule::in(array_keys($field['options']))],
                'emails' => ['nullable', 'string', 'max:1000', function (string $attribute, mixed $value, \Closure $fail): void {
                    foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $email) {
                        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $fail("Not a valid email address: {$email}");
                        }
                    }
                }],
                'textarea' => ['nullable', 'string', 'max:2000'],
                default => ['nullable', 'string', 'max:500'],
            };
        }

        return $rules;
    }
}
