<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{Controller,HttpException};
final class GlAccountController extends Controller
{
 public function index(): void {$this->view('accounting::list',['title'=>t('Chart of accounts'),'list'=>'gl_accounts','help'=>t('Account types follow Odoo. Link each safe or bank to its own bank-and-cash account to see it separately on the balance sheet.'),'kind'=>'accounts']);}
 public function create(): void {$this->view('accounting::form',['title'=>t('New ledger account'),'record'=>[],'fields'=>GlAccountRepository::fields(),'action'=>route('gl.accounts.store'),'button'=>t('Save account')]);}
 public function store(): void {$id=GlAccountRepository::save($_POST);$this->redirect(route('gl.accounts.show',['id'=>$id]));}
 public function show(int $id): void {$r=GlAccountRepository::find($id)??throw new HttpException(404,'Account unavailable.');$this->view('accounting::account',['title'=>$r['code'].' · '.$r['name'],'record'=>$r,'hasLines'=>GlAccountRepository::hasLines($id)]);}
 public function edit(int $id): void {$r=GlAccountRepository::find($id)??throw new HttpException(404,'Account unavailable.');$this->view('accounting::form',['title'=>t('Edit ledger account'),'record'=>$r,'fields'=>GlAccountRepository::fields($r),'action'=>route('gl.accounts.update',['id'=>$id]),'button'=>t('Save account'),'changeReason'=>true]);}
 public function update(int $id): void {GlAccountRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('gl.accounts.show',['id'=>$id]));}
 public function delete(int $id): void {GlAccountRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('gl.accounts.index'));}
}
