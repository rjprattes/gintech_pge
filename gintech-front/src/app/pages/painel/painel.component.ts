import { Component, HostListener, OnDestroy, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Router, RouterModule } from '@angular/router';
import { EquipamentoService } from '../../services/equipamento.service';

@Component({
  selector: 'app-painel',
  standalone: true,
  imports: [CommonModule, RouterModule],
  templateUrl: './painel.component.html'
})
export class PainelComponent implements OnInit, OnDestroy {
  private router = inject(Router);
  private equipamentoService = inject(EquipamentoService);
  private intervaloAtualizacao: ReturnType<typeof setInterval> | null = null;

  funcionario: any = null;
  nivelAcesso = 'operador';

  carregando = true;
  erroCarregamento = '';

  resumo = {
    total: 0,
    ativos: 0,
    manutencao: 0,
    transferidos: 0,
    inativos: 0
  };

  porTipo: { tipo: string; total: number }[] = [];
  topSetores: { setor: string; total: number }[] = [];
  ultimasMovimentacoes: any[] = [];

  ngOnInit() {
    const dados = localStorage.getItem('funcionario');
    if (dados) {
      this.funcionario = JSON.parse(dados);
      this.nivelAcesso = this.funcionario.nivel_acesso || 'operador';
    }

    this.carregarDashboard();

    this.intervaloAtualizacao = setInterval(() => {
      if (!document.hidden) {
        this.carregarDashboard(true);
      }
    }, 20000);
  }

  ngOnDestroy() {
    if (this.intervaloAtualizacao) {
      clearInterval(this.intervaloAtualizacao);
    }
  }

  @HostListener('window:focus')
  onWindowFocus() {
    if (!document.hidden) {
      this.carregarDashboard(true);
    }
  }

  carregarDashboard(silencioso: boolean = false) {
    if (!silencioso) {
      this.carregando = true;
    }
    this.erroCarregamento = '';

    this.equipamentoService.obterDashboard().subscribe({
      next: (res) => {
        if (res?.resumo) {
          this.resumo = {
            total: res.resumo.total || 0,
            ativos: res.resumo.ativos || 0,
            manutencao: res.resumo.manutencao || 0,
            transferidos: res.resumo.transferidos || 0,
            inativos: res.resumo.inativos || 0
          };
        }
        this.porTipo = res?.por_tipo || [];
        this.topSetores = res?.top_setores || [];
        this.ultimasMovimentacoes = res?.ultimas_movimentacoes || [];
        this.carregando = false;
      },
      error: () => {
        this.erroCarregamento = 'Não foi possível carregar os indicadores do dashboard.';
        this.carregando = false;
      }
    });
  }

  percentual(valor: number, base: number = this.resumo.total): number {
    if (!base || base <= 0) return 0;
    return Math.round((valor / base) * 100);
  }

  larguraBarra(valor: number, maximo: number): number {
    if (!maximo || maximo <= 0 || valor <= 0) return 0;
    return Math.max(4, Math.round((valor / maximo) * 100));
  }

  get maiorSetorTotal(): number {
    return this.topSetores.length ? this.topSetores[0].total : 0;
  }

  sair() {
    localStorage.removeItem('token');
    localStorage.removeItem('funcionario');
    this.router.navigate(['/login']);
  }
}