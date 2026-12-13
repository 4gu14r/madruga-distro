<?php

namespace Tests\Feature;

use App\Models\Transition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DiagTest extends TestCase
{
    use RefreshDatabase;

    public function test_diag(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'transition.action.create', 'guard_name' => 'web']));

        $gate = Gate::forUser($user)->inspect('create', Transition::class);
        $r = $this->actingAs($user)->post(route('transitions.store'), ['type' => 'ADJUSTMENT']);

        dump([
            'banco' => config('database.default') . ' / ' . config('database.connections.' . config('database.default') . '.database'),
            'gate_permitiu' => $gate->allowed(),
            'gate_mensagem' => $gate->message(),
            'status_http' => $r->status(),
            'redireciona_para' => $r->headers->get('Location'),
        ]);

        $this->assertTrue(true);
    }
}