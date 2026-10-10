<?php
declare(strict_types=1);
namespace App\Modules\Finance;
use App\Core\{Controller,HttpException,Audit,Pdf,View};
final class FinanceController extends Controller
{
 public function ledger(): void {$this->view('finance::list',['title'=>t('Account ledger'),'kind'=>'ledger','list'=>'account_ledger']);}
 public function index(): void {$this->view('finance::list',['title'=>t('Finance accounts'),'kind'=>'accounts','list'=>'finance_accounts']);}
 public function create(): void {$this->view('finance::form',['title'=>t('New finance account'),'record'=>[],'fields'=>AccountRepository::fields(),'action'=>route('finance.accounts.store'),'button'=>t('Save account')]);}
 public function store(): void {$id=AccountRepository::save($_POST);$this->redirect(route('finance.accounts.show',['id'=>$id]));}
 private function fields(array $r): array {$f=AccountRepository::fields();if(!AccountRepository::balancesAllowed((int)$r['id']))unset($f['min_balance']);return $f;}
 public function edit(int $id): void {$r=AccountRepository::find($id,'finance.accounts.edit')??throw new HttpException(404,'Account unavailable.');$this->view('finance::form',['title'=>t('Edit finance account'),'record'=>$r,'fields'=>$this->fields($r),'action'=>route('finance.accounts.update',['id'=>$id]),'button'=>t('Save account'),'changeReason'=>true]);}
 public function update(int $id): void {AccountRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('finance.accounts.show',['id'=>$id]));}
 public function show(int $id): void {$r=AccountRepository::find($id)??throw new HttpException(404,'Account unavailable.');$access=[];foreach(['edit','delete','export'] as $v)$access[$v]=AccountRepository::find($id,'finance.accounts.'.$v)!==null;$access['balances']=AccountRepository::balancesAllowed($id);$access['adjust']=AccountRepository::find($id,'finance.adjustments.create')!==null && $access['balances'];$this->view('finance::account',['title'=>$r['code'].' · '.$r['name'],'record'=>$r,'access'=>$access,'ledger'=>$access['balances']?AccountRepository::ledger($id):[]]);}
 public function delete(int $id): void {AccountRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('finance.accounts.index'));}
 public function pdf(int $id): void {$r=AccountRepository::find($id)??throw new HttpException(404,'Account unavailable.');AccountRepository::find($id,'finance.accounts.export')??throw new HttpException(403,'Account outside export scope.');$pdf=Pdf::make('A4');$pdf->WriteHTML(View::partial('finance::pdf',['record'=>$r,'ledger'=>AccountRepository::balancesAllowed($id)?AccountRepository::ledger($id):[],'balances'=>AccountRepository::balancesAllowed($id)]));Audit::log('finance_account',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="account-'.$id.'.pdf"');echo $pdf->Output('','S');}
}
