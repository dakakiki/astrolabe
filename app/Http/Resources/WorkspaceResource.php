<?php

namespace App\Http\Resources;

use App\Models\Workspace;
use App\Support\Portal\PracticeLogo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Workspace
 */
class WorkspaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            // Settings → Branding: what clients see in the portal (Phase 9a).
            'display_name' => $this->display_name,
            'brand_color' => $this->brand_color,
            'logo_url' => PracticeLogo::appUrl($this->resource),
            'default_locale' => $this->default_locale,
            'timezone' => $this->timezone,
            // Derived from the time zone; used as the default country in forms.
            'country_code' => $this->countryCode(),
            'default_currency' => $this->default_currency,
            'default_house_system' => $this->default_house_system->value,
            'default_zodiac_mode' => $this->default_zodiac_mode->value,
            'default_ayanamsa' => $this->default_ayanamsa?->value,
            // Always complete: stored values laid over the defaults.
            'aspect_orbs' => $this->aspectSettings()->toArray(),
            'transit_orbs' => $this->transitSettings()->toArray(),
            'role' => $request->user()?->roleIn($this->resource)?->value,
            // Scheduled for deletion: the SPA shows only the closing screen. `by_system`: the sweep
            // scheduled it after 90 read-only days (docs/spec/07) — a plan keeps it, not "Cancel".
            'deletion' => $this->deletes_at === null ? null : [
                'requested_at' => $this->deletion_requested_at?->toIso8601ZuluString(),
                'deletes_at' => $this->deletes_at->toIso8601ZuluString(),
                'by_system' => $this->deletion_requested_by === null,
            ],
            // The trial or plan (docs/spec/07, B1): banners, the Upgrade button, locked features.
            'subscription' => $this->subscription()->toArray(),
        ];
    }
}
