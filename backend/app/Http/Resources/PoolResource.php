<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PoolResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canManage = $user->is_admin || $this->manager_id === $user->id;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'round_points' => $this->round_points,
            'fee_type' => $this->fee_type,
            'fee_cents' => $this->fee_cents,
            'round_prize_cents' => $this->round_prize_cents,
            'manager_name' => $this->manager?->name,
            'members_count' => $this->whenCounted('members'),
            'can_manage' => $canManage,
            'is_member' => $this->whenHas('is_member'),
            // Los tokens son llaves de entrada: solo salen hacia quien puede invitar.
            'invite_token' => $this->when($canManage, $this->invite_token),
            'manager_token' => $this->when($user->is_admin, $this->manager_token),
        ];
    }
}
