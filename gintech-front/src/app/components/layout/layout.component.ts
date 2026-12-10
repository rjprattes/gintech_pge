import { Component, HostListener, OnInit, inject } from '@angular/core';
import { Router, RouterModule } from '@angular/router';
import { CommonModule } from '@angular/common';
import { AssinaturaInstitucionalComponent } from '../assinatura-institucional/assinatura-institucional.component';

@Component({
  selector: 'app-layout',
  standalone: true,
  imports: [RouterModule, CommonModule, AssinaturaInstitucionalComponent],
  templateUrl: './layout.component.html'
})
export class LayoutComponent implements OnInit {
  private router = inject(Router);
  private readonly BREAKPOINT_MENU = 1024;

  telaCompacta = false;
  menuAberto = true;
  nomeUsuario = '';
  iniciaisUsuario = 'US';
  nivelAcesso = 'operador';
  temaAtual: 'pge' | 'es' = 'pge';

  ngOnInit() {
    const funcionario = JSON.parse(localStorage.getItem('funcionario') || '{}');
    this.nomeUsuario = funcionario.nome || 'Usuário';
    this.iniciaisUsuario = this.gerarIniciais(this.nomeUsuario);
    this.nivelAcesso = funcionario.nivel_acesso || 'operador';

    const temaSalvo = localStorage.getItem('gintech_tema');
    this.temaAtual = temaSalvo === 'es' ? 'es' : 'pge';
    this.aplicarTema(this.temaAtual);

    this.telaCompacta = window.innerWidth < this.BREAKPOINT_MENU;
    this.menuAberto = !this.telaCompacta;
  }

  private gerarIniciais(nome: string): string {
    const partes = nome.trim().split(/\s+/).filter(Boolean);
    if (partes.length === 0) return 'US';
    if (partes.length === 1) return partes[0].slice(0, 2).toUpperCase();
    return (partes[0][0] + partes[partes.length - 1][0]).toUpperCase();
  }

  private aplicarTema(tema: 'pge' | 'es') {
    document.documentElement.setAttribute('data-tema', tema);
    localStorage.setItem('gintech_tema', tema);
  }

  alternarTema(tema?: 'pge' | 'es') {
    this.temaAtual = tema ?? (this.temaAtual === 'pge' ? 'es' : 'pge');
    this.aplicarTema(this.temaAtual);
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
