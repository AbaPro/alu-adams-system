<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{Controller,HttpException};
final class FinanceSetupController extends Controller
{
 public function index(string $kind): void {[, $name]=FinanceSetupRepository::definition($kind);$this->view('accounting::setup',['title'=>t($name),'kind'=>$kind,'rows'=>FinanceSetupRepository::rows($kind)]);}
 private function form(string $kind,array $r): void {$this->view('finance::form',['title'=>t(($r?'Edit ':'New ').FinanceSetupRepository::definition($kind)[1]),'record'=>$r,'fields'=>FinanceSetupRepository::fields($kind),'action'=>route($r?'gl.setup.update':'gl.setup.store',['kind'=>$kind]+($r?['id'=>$r['id']]:[])),'button'=>t('Save'),'changeReason'=>(bool)$r,'context'=>t('These records classify financial entries. Changing setup never moves money.')]);}
 public function create(string $kind): void {$this->form($kind,[]);}
 public function edit(string $kind,int $id): void {$this->form($kind,FinanceSetupRepository::find($kind,$id)??throw new HttpException(404,'Record unavailable.'));}
 public function store(string $kind): void {FinanceSetupRepository::save($kind,$_POST);$this->redirect(route('gl.setup.index',['kind'=>$kind]));}
 public function update(string $kind,int $id): void {FinanceSetupRepository::save($kind,$_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('gl.setup.index',['kind'=>$kind]));}
}
