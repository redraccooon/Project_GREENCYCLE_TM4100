<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTreeRequest;
use App\Http\Resources\TreeResource;
use App\Models\Tree;
use App\Models\TreeType;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TreeController extends Controller
{
    // Lista solo los árboles del usuario autenticado, del más reciente al más antiguo
    public function index(Request $request)
    {
        $trees = $request->user()
            ->trees()
            ->with('treeType')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return TreeResource::collection($trees);
    }

    // 403 si el árbol es de otra persona (TreePolicy::view); 404 si no existe
    public function show(Tree $tree): TreeResource
    {
        Gate::authorize('view', $tree);

        return new TreeResource($tree->load('treeType'));
    }

    // Planta un árbol. El cliente solo elige tree_type_id; el resto lo define el servidor
    public function store(StoreTreeRequest $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $type = TreeType::findOrFail($request->validated('tree_type_id'));

            // Fila del usuario bloqueada y leída fresca de la BD: evita gastar monedas dos veces
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);

            if ($user->green_coins < $type->cost) {
                return response()->json([
                    'error' => 'No tienes suficientes green coins para plantar este árbol.',
                    'code' => 'INSUFFICIENT_FUNDS',
                    'required' => $type->cost,
                    'balance' => $user->green_coins,
                ], Response::HTTP_CONFLICT);
            }

            if ($type->cost > 0) {
                $user->decrement('green_coins', $type->cost);
            }

            // user_id lo asigna la relación; level/health/progress/status vienen de $attributes
            $tree = $user->trees()->create(['tree_type_id' => $type->id]);

            return (new TreeResource($tree->load('treeType')))
                ->response()
                ->setStatusCode(Response::HTTP_CREATED);
        });
    }
}
