<?php

namespace App\Http\Controllers\Api;

use App\Enums\TreeStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TreeResource;
use App\Models\Tree;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TreeHarvestController extends Controller
{
    // Orden: propiedad (403) → estado MATURE (409) → cosecha y pago de la recompensa
    public function store(Request $request, Tree $tree): JsonResponse
    {
        Gate::authorize('harvest', $tree);

        return DB::transaction(function () use ($request, $tree) {
            $tree = Tree::query()->with('treeType')->lockForUpdate()->findOrFail($tree->id);

            // Un doble clic llega aquí con el árbol ya HARVESTED, así que no se paga dos veces
            if (! $tree->status->canBeHarvested()) {
                return response()->json([
                    'error' => 'El árbol no está listo para cosecharse.',
                    'code' => 'TREE_NOT_HARVESTABLE',
                    'status' => $tree->status->value,
                ], Response::HTTP_CONFLICT);
            }

            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $reward = $tree->treeType->harvest_reward; // viene del catálogo, nunca del cliente

            $tree->forceFill([
                'status' => TreeStatus::Harvested,
                'harvested_at' => now(),
            ])->save();

            $user->increment('green_coins', $reward);

            return response()->json([
                'message' => 'Árbol cosechado con éxito',
                'reward' => $reward,
                'green_coins' => $user->green_coins,
                'tree' => new TreeResource($tree),
            ], Response::HTTP_OK);
        });
    }
}
