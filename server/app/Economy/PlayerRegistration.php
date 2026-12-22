<?php

namespace App\Economy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PlayerRegistration
{
    public function __construct(
        private readonly TerraGoldLedger $ledger,
        private readonly WheatProductionService $production,
        private readonly StarterPlotLease $plots,
    ) {}

    public function register(string $name, string $email, string $password): User
    {
        return DB::transaction(function () use ($name, $email, $password): User {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
            ]);
            $this->ledger->issueStarter($user);
            $this->production->grantStarterWorkers($user);
            $this->plots->grant($user);

            return $user;
        });
    }
}
