<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmCampaign;
use App\Services\Zoho\ZohoClient;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CampaignController extends Controller
{
    public function index()
    {
        return CrmCampaign::latest()->paginate(30);
    }

    public function show(CrmCampaign $campaign)
    {
        return $campaign;
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $campaign = CrmCampaign::create([...$this->validated($request), 'created_by' => $request->user()->id, 'status' => 'draft']);
        $audit->record('campaign.drafted', 'Marketing draft created.', $campaign, after: $campaign->toArray());

        return response()->json($campaign, 201);
    }

    public function update(Request $request, CrmCampaign $campaign, AuditLogger $audit)
    {
        abort_unless($campaign->status === 'draft', 409, 'Only local drafts can be edited.');
        $before = $campaign->toArray();
        $campaign->update($this->validated($request));
        $audit->record('campaign.updated', 'Marketing draft updated.', $campaign, $before, $campaign->fresh()->toArray());

        return $campaign;
    }

    public function destroy(CrmCampaign $campaign, AuditLogger $audit)
    {
        abort_unless($campaign->status === 'draft', 409, 'Only local drafts can be archived.');
        $audit->record('campaign.archived', 'Marketing draft archived.', $campaign, before: $campaign->toArray());
        $campaign->delete();

        return response()->noContent();
    }

    public function sync(Request $request, CrmCampaign $campaign, ZohoClient $zoho, AuditLogger $audit)
    {
        abort_unless($campaign->channel === 'email', 422, 'SMS and WhatsApp need their Zoho channel setup before provider sync.');
        abort_unless($zoho->configured('campaigns'), 503, 'Connect Zoho Campaigns before syncing a draft.');
        $data = $request->validate(['from_email' => ['required', 'email'], 'from_name' => ['nullable', 'string', 'max:160'], 'topic_id' => ['required', 'string', 'max:100'], 'content_url' => ['required', 'url:https', 'max:2000'], 'list_keys' => ['required', 'array', 'min:1', 'max:50'], 'list_keys.*' => ['required', 'string', 'max:100']]);
        // Do not retry an uncertain provider write: a timeout could still create a draft.
        DB::transaction(function () use ($campaign) {
            $locked = CrmCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft' && ! $locked->provider_id, 409, 'Already synced or awaiting provider reconciliation.');
            $locked->update(['status' => 'syncing']);
        });
        try {
            $result = $zoho->request('campaigns', 'POST', '/api/v1.1/createCampaign', ['resfmt' => 'JSON', 'campaignname' => $campaign->name, 'subject' => $campaign->subject, 'from_email' => $data['from_email'], 'from_name' => $data['from_name'] ?? 'Karossy Travels', 'topicId' => $data['topic_id'], 'content_url' => $data['content_url'], 'list_details' => json_encode(array_fill_keys($data['list_keys'], []))]);
            if (empty($result['campaignKey'])) {
                throw new \RuntimeException('Zoho did not return a campaign reference. Reconcile the draft in Zoho.');
            }
            $campaign->update(['provider_id' => $result['campaignKey'], 'status' => 'provider_draft']);
            $audit->record('campaign.synced', 'Email campaign saved as a draft in Zoho. No messages sent.', $campaign);
        } catch (\Throwable $error) {
            $campaign->update(['status' => 'reconcile_required']);
            throw $error;
        }

        return $campaign->fresh();
    }

    private function validated(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:160'], 'channel' => ['required', Rule::in(['email', 'sms', 'whatsapp'])], 'subject' => ['nullable', 'required_if:channel,email', 'string', 'max:255'], 'body' => ['required', 'string', 'max:50000'], 'audience' => ['nullable', 'array'], 'audience.description' => ['nullable', 'string', 'max:1000']]);
    }
}
