<?php

namespace App\Policies;

use App\Models\Ingrediente;
use App\Models\User;

class IngredientePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->esAdministradorActivo($user);
    }

    public function create(User $user): bool
    {
        return $this->esAdministradorActivo($user);
    }

    public function update(User $user, Ingrediente $ingrediente): bool
    {
        return $this->esAdministradorActivo($user);
    }

    public function delete(User $user, Ingrediente $ingrediente): bool
    {
        return $this->esAdministradorActivo($user);
    }

    private function esAdministradorActivo(User $user): bool
    {
        return $user->esAdministrador() && $user->estaActivo();
    }
}
