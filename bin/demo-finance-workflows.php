<?php
declare(strict_types=1);
/** Fictional local training examples. Loaded only by the production-guarded seed-demo entry point. */
function seedFinanceWorkflowDemo(): void
{
    if (env('APP_ENV') === 'production') { throw new RuntimeException('No production demo data.'); }
    if (\App\Core\DB::value("SELECT id FROM projects WHERE code='DEMO-FINANCE-2026'")) { seedFinanceStatementTrainingDraft(); return; }
    $db=\App\Core\DB::class;
    $admin=(int)$db::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1'); actAs($admin);
    $db::transaction(function()use($db,$admin){
        $s=\App\Modules\Accounting\FinanceSetupRepository::class;
        $b=\App\Modules\Receivables\PricedBillingRepository::class;
        $c=\App\Modules\Contracts\ContractRepository::class;
        $client=$db::insert('clients',['code'=>'DEMO-FINANCE','name'=>'Fictional Horizon Development — training','type'=>'company','created_by'=>$admin]);
        $project=$db::insert('projects',['code'=>'DEMO-FINANCE-2026','name'=>'Fictional Horizon facade — training','client_id'=>$client,'project_manager_id'=>$admin,'created_by'=>$admin]);
        $s::save('analytics',['code'=>'DEMO-FIN-OPERATING','name'=>'Fictional Horizon project — training','kind'=>'project','cost_group'=>'operating','project_id'=>$project,'client_id'=>$client,'is_active'=>1]);
        $s::save('analytics',['code'=>'DEMO-FIN-OFFICE','name'=>'Fictional central office — training','kind'=>'cost_centre','cost_group'=>'management','is_active'=>1]);
        $holder=$s::save('parties',['code'=>'DEMO-FIN-HOLDER','name'=>'Fictional field representative — training','is_active'=>1]);
        $s::save('parties',['code'=>'DEMO-FIN-CLIENT','name'=>'Fictional Horizon Development — training','client_id'=>$client,'is_active'=>1]);
        $contract=$c::save(['number'=>'DEMO-FINANCE-CONTRACT','project_id'=>$project,'value'=>'114000','vat_rate'=>'14','advance_payment_pct'=>'20','retention_pct'=>'5','start_date'=>day(-30),'end_date'=>day(365),'scope'=>'Fictional training facade contract. No real customer obligations.']);
        $l=$b::saveItem('boq',$contract,['code'=>'CW-01','description'=>'Fictional curtain wall assembly — training','unit'=>'piece','qty'=>'10','rate'=>'10000','supply_aluminium'=>'45','supply_glass'=>'25','install_aluminium'=>'20','install_glass'=>'10']);
        $b::saveItem('deductions',$contract,['code'=>'STAMPS','label'=>'Fictional document stamps — training','deduction_group'=>'B','basis'=>'fixed','rate'=>'0','fixed_amount'=>'100','once_only'=>1,'treatment'=>'other','gl_account_id'=>\App\Modules\Accounting\GlAccountRepository::mapped('purchases')['id']]);
        $file=demoPdf('Fictional signed facade contract — training only');\App\Core\Attachments::store($file,'contract',$contract,'contract');unlink($file['tmp_name']);$c::sign($contract,['signed_date'=>day(-30)]);
        \App\Modules\Receivables\ReceivableRepository::save('ipcs',['project_id'=>$project,'currency'=>'EGP','billing_mode'=>'boq','period_from'=>day(-30),'period_to'=>day(-1),'submission_due_at'=>day(7),'advance_recovery'=>'0','progress_lines'=>[$l=>['supply_aluminium'=>'100','supply_glass'=>'60','install_aluminium'=>'20','install_glass'=>'0']],'description'=>'Fictional first milestone certificate — training only']);
        $account=(int)$db::value("SELECT id FROM finance_accounts WHERE deleted_at IS NULL AND is_active=1 AND initialized_at IS NOT NULL AND currency='EGP' ORDER BY id LIMIT 1");
        if($account){
            \App\Modules\ClientAdvances\AdvanceRepository::save(['project_id'=>$project,'account_id'=>$account,'method'=>'cash','date'=>day(0),'reference'=>'DEMO-FINANCE-ADVANCE','amount'=>'20000','description'=>'Fictional customer deposit draft — training only']);
            \App\Modules\Custody\CustodyRepository::save(['party_id'=>$holder,'account_id'=>$account,'amount'=>'500','given_at'=>day(0),'settle_by'=>day(7),'purpose'=>'Fictional no-login representative advance — training only']);
            \App\Modules\TreasuryStatements\StatementRepository::save(['account_id'=>$account,'date_from'=>day(-30),'date_to'=>day(0),'opening_balance'=>'0','ending_balance'=>'0','description'=>'Fictional statement draft — training only. Replace declared balances from the signed count before approval.']);
        }
    });
    seedFinanceStatementTrainingDraft();
    echo "fictional finance workflow examples ok\n";
}

/** Prepare a matched but unclosed signed fictional count; never moves or closes treasury cash. */
function seedFinanceStatementTrainingDraft(): void
{
 if(env('APP_ENV')==='production')throw new RuntimeException('No production demo data.');
 $db=\App\Core\DB::class;$t=\App\Modules\TreasuryStatements\StatementRepository::class;
 actAs((int)$db::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1'));
 $id=(int)$db::value("SELECT id FROM treasury_statements WHERE description LIKE 'Fictional statement draft — training only.%' ORDER BY id LIMIT 1");if(!$id)return;
 $db::transaction(function()use($id,$t,$db){$r=$t::find($id);if(!$r || $r['status']!=='draft' || $t::lines($id) || $r['kind']!=='safe')return;
  $first=$db::value('SELECT MIN(date) FROM ledger_entries WHERE account_id=?',[$r['account_id']]);if($first)$r['date_from']=$first;
  $totals=$t::totals($r);$t::save(['account_id'=>$r['account_id'],'date_from'=>$r['date_from'],'date_to'=>$r['date_to'],'opening_balance'=>$totals['ledger_opening'],'ending_balance'=>$totals['ledger_ending'],'description'=>'Fictional statement draft — training only. Signed cash count prepared for independent review.'],$id,'Fictional signed count balances checked for training');$t::fillCash($id);
  if($db::value("SELECT id FROM attachments WHERE entity_type='treasury_statement' AND entity_id=? AND deleted_at IS NULL",[$id]))return;
  $paper=demoPdf('Fictional signed treasury count — training only');\App\Core\Attachments::store($paper,'treasury_statement',$id,'scan');unlink($paper['tmp_name']);
 });
}
