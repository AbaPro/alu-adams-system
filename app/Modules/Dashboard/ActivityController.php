<?php
declare(strict_types=1);
namespace App\Modules\Dashboard;
use App\Core\Controller;
final class ActivityController extends Controller
{
 public function index(): void {$this->view('dashboard::activity',['title'=>t('People activity')]);}
}
