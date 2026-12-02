<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditEvent;
use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateWorkspaceRequest;
use App\Http\Resources\WorkspaceResource;
use App\Support\Audit\Audit;
use App\Support\Subscription\SubscriptionRefusal;
use App\Support\Tenancy\CurrentWorkspace;

/**
 * The current workspace. There is deliberately no {workspace} route parameter:
 * a request can only ever address the workspace it acts in.
 */
class WorkspaceController extends Controller
{
    /** Settings → Branding: what clients see in the portal. */
    private const BRANDING = ['display_name', 'brand_color'];

    public function show(CurrentWorkspace $current): WorkspaceResource
    {
        return WorkspaceResource::make($current->get());
    }

    public function update(UpdateWorkspaceRequest $request, CurrentWorkspace $current): WorkspaceResource
    {
        $workspace = $current->get();
        $workspace->fill($request->workspaceAttributes());

        // Branding goes with the portal: in the trial and on Professional, not on Solo
        // (docs/spec/07). Every section saves through this one endpoint, so only a change
        // of the name or colour clients see is refused (clearing them too); the rest, or
        // branding sent back as it already is, saves on Solo as before.
        if ($workspace->isDirty(self::BRANDING) && ! $workspace->subscription()->allows(PlanFeature::Branding)) {
            throw SubscriptionRefusal::feature(PlanFeature::Branding);
        }

        $workspace->save();

        if ($workspace->wasChanged()) {
            Audit::record(AuditEvent::PracticeSettingsChanged, $workspace, [
                'fields' => array_values(array_diff(array_keys($workspace->getChanges()), ['updated_at'])),
            ]);
        }

        return WorkspaceResource::make($workspace);
    }
}
