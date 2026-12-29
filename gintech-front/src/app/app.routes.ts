import { Routes } from '@angular/router';
import { LoginComponent } from './pages/login/login.component';
import { PainelComponent } from './pages/painel/painel.component';
import { EquipamentosComponent } from './pages/equipamentos/equipamentos';
import { LayoutComponent } from './components/layout/layout.component';
import { authGuard } from './guards/auth.guard';
import { adminGuard } from './guards/admin-guard';
import { LogsComponent } from './pages/logs/logs.component';
import { AdminComponent } from './pages/admin/admin.component';
import { PerfilComponent } from './pages/perfil/perfil.component';
import { ChamadosComponent } from './pages/chamados/chamados.component';

export const routes: Routes = [
  { path: 'login', component: LoginComponent },
  
  // O Layout protege todas as rotas filhas com o authGuard
  { 
    path: '', 
    component: LayoutComponent, 
    canActivate: [authGuard],
    children: [
      { path: 'painel', component: PainelComponent },
      { path: 'equipamentos', component: EquipamentosComponent },
      { path: 'chamados', component: ChamadosComponent },
      { path: 'perfil', component: PerfilComponent },
      { path: '', redirectTo: 'painel', pathMatch: 'full' },
      { path: 'logs', component: LogsComponent, canActivate: [adminGuard] },
      { path: 'admin', component: AdminComponent, canActivate: [adminGuard] }
    ]
  },
  
  { path: '**', redirectTo: '/login' }
];