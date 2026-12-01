<?php

namespace App\Console\Commands;

use App\Enums\IntegrationProvider;
use App\Models\Integration;
use App\Service\MercadoPagoService;
use Illuminate\Console\Command;

/**
 * Recreates missing Mercado Pago transactions from the payments already mirrored (MercadoPagoService::rebuild),
 * without calling the API. What a user deleted stays deleted. Safe to run again: nothing is duplicated.
 */
class MercadoPagoRebuildCommand extends Command
{
    protected $signature = 'mercadopago:rebuild {--company= : Só esta empresa (id)}';

    protected $description = 'Recria os lançamentos do Mercado Pago que faltam, a partir dos pagamentos já importados';

    public function handle(MercadoPagoService $mercadoPago): int
    {
        $integrations = Integration::withoutGlobalScope('company')->with('company')
            ->where('provider', IntegrationProvider::MercadoPago)
            ->when($this->option('company'), fn ($q, $id) => $q->where('company_id', $id))
            ->get();

        foreach ($integrations as $integration) {
            $result = $mercadoPago->rebuild($integration);
            $this->line("Empresa {$integration->company_id}: {$result['payments']} pagamento(s), {$result['created']} lançamento(s) recriado(s), {$result['kept_deleted']} mantido(s) como excluído(s).");
        }

        if ($integrations->isEmpty()) {
            $this->line('Nenhuma integração do Mercado Pago.');
        }

        return self::SUCCESS;
    }
}
