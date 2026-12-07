import { Component, OnInit, inject } from '@angular/core';
import { Router, RouterModule } from '@angular/router';
import { CommonModule } from '@angular/common';

@Component({
  selector: 'app-layout',
  standalone: true,
  imports: [RouterModule, CommonModule],
  templateUrl: './layout.component.html'
})
export class LayoutComponent implements OnInit {
  private router = inject(Router);
  menuAberto = true;
  nomeUsuario = '';
  nivelAcesso = 'operador';

  ngOnInit() {
    const funcionario = JSON.parse(localStorage.getItem('funcionario') || '{}');
    this.nomeUsuario = funcionario.nome || 'Usuário';
    this.nivelAcesso = funcionario.nivel_acesso || 'operador';
  }

  alternarMenu() {
    this.menuAberto = !this.menuAberto;
  }

  sair() {
    localStorage.removeItem('token');
    localStorage.removeItem('funcionario');
    this.router.navigate(['/login']);
  }
}
