import { Component, HostListener, OnInit, inject } from '@angular/core';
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
  private readonly BREAKPOINT_MENU = 1024;

  telaCompacta = false;
  menuAberto = true;
  nomeUsuario = '';
  nivelAcesso = 'operador';

  ngOnInit() {
    const funcionario = JSON.parse(localStorage.getItem('funcionario') || '{}');
    this.nomeUsuario = funcionario.nome || 'Usuário';
    this.nivelAcesso = funcionario.nivel_acesso || 'operador';

    this.telaCompacta = window.innerWidth < this.BREAKPOINT_MENU;
    this.menuAberto = !this.telaCompacta;
  }

  @HostListener('window:resize')
  onResize() {
    const eraCompacta = this.telaCompacta;
    this.telaCompacta = window.innerWidth < this.BREAKPOINT_MENU;

    if (this.telaCompacta && !eraCompacta) {
      this.menuAberto = false;
    } else if (!this.telaCompacta && eraCompacta) {
      this.menuAberto = true;
    }
  }

  @HostListener('document:keydown.escape')
  onEscape() {
    if (this.telaCompacta && this.menuAberto) {
      this.menuAberto = false;
    }
  }

  alternarMenu() {
    this.menuAberto = !this.menuAberto;
  }

  fecharMenuEmTelaCompacta() {
    if (this.telaCompacta) {
      this.menuAberto = false;
    }
  }

  sair() {
    localStorage.removeItem('token');
    localStorage.removeItem('funcionario');
    this.router.navigate(['/login']);
  }
}
