<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Settings\Actions\SendTestMailAction;
use App\Domain\Settings\Actions\UpdateMailSettingsAction;
use App\Domain\Settings\Mail\MailFailure;
use App\Domain\Settings\Mail\TenantMailManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TestMailSettingsRequest;
use App\Http\Requests\Settings\UpdateMailSettingsRequest;
use App\Models\TenantMailSetting;
use App\Models\TenantSetting;
use Illuminate\Support\Facades\Gate;

/**
 * The tenant's outgoing mailbox — system admin only (TenantSettingPolicy). The password goes in and never comes out:
 * the answer only says whether one is saved.
 */
class MailSettingsController extends Controller
{
    public function __construct(private readonly TenantMailManager $mail) {}

    public function show()
    {
        Gate::authorize('viewAny', TenantSetting::class);

        return response()->json(['data' => $this->payload(TenantMailSetting::current())]);
    }

    public function update(UpdateMailSettingsRequest $request, UpdateMailSettingsAction $action)
    {
        return response()->json(['data' => $this->payload($action->execute($request->validated(), $request->user()))]);
    }

    /** 200 whether the e-mail went out or not: the answer is the result of the test (`data.last_test`). */
    public function test(TestMailSettingsRequest $request, SendTestMailAction $action)
    {
        $row = $action->execute($request->settings(), $request->validated('test_to'));

        return response()->json(['data' => ['last_test' => $this->lastTest($row)]]);
    }

    private function payload(TenantMailSetting $row): array
    {
        return [
            'enabled' => $row->enabled,
            'host' => $row->host,
            'port' => $row->port,
            'encryption' => $row->encryption,
            'username' => $row->username,
            'has_password' => $row->hasPassword(),
            'from_address' => $row->from_address,
            'from_name' => $row->from_name,
            'server_default_delivers' => $this->mail->serverDefaultDelivers(),
            'last_test' => $this->lastTest($row),
        ];
    }

    /** `current`: the result is about the settings in use now, not about ones that were changed since (or never saved). */
    private function lastTest(TenantMailSetting $row): ?array
    {
        if ($row->last_test_at === null) {
            return null;
        }

        $inUse = $row->enabled ? $row->smtp()->fingerprint() : SendTestMailAction::SERVER_DEFAULT_KEY;

        return [
            'at' => $row->last_test_at->toIso8601String(),
            'at_label' => $row->last_test_at->format('Y-m-d H:i'),
            'ok' => $row->last_test_ok,
            'code' => $row->last_test_code,
            'message' => MailFailure::message((string) $row->last_test_code),
            'to' => $row->last_test_to,
            'current' => $row->last_test_key !== null && hash_equals($inUse, $row->last_test_key),
        ];
    }
}
