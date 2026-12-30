import { Component, HostListener, OnDestroy, OnInit, inject } from '@angular/core';
import { Router, RouterModule } from '@angular/router';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Subscription } from 'rxjs';
import { AssinaturaInstitucionalComponent } from '../assinatura-institucional/assinatura-institucional.component';
import {
  NotificacaoItem,
  NotificacaoPreferencias,
  NotificacaoService
} from '../../services/notificacao.service';

@Component({
  selector: 'app-layout',
  standalone: true,
  imports: [RouterModule, CommonModule, FormsModule, AssinaturaInstitucionalComponent],
  templateUrl: './layout.component.html'
})
export class LayoutComponent implements OnInit, OnDestroy {
  private router = inject(Router);
  private notificacaoService = inject(NotificacaoService);
  private readonly BREAKPOINT_MENU = 1024;
  private intervaloNotificacoes: ReturnType<typeof setInterval> | null = null;
  private subAtualizacaoNotificacoes: Subscription | null = null;
  private timerToast: ReturnType<typeof setTimeout> | null = null;
  private chavesJaVistas = new Set<string>();
  private primeiraCargaNotificacoes = true;

  telaCompacta = false;
  menuAberto = true;
  nomeUsuario = '';
  iniciaisUsuario = 'US';
  nivelAcesso = 'operador';
  temaAtual: 'pge' | 'es' = 'pge';

  // Central de Notificações (exclusivo Admin e Master)
  painelNotificacoesAberto = false;
  modoConfigNotificacoes = false;
  filtroNotificacoes: 'todas' | 'acesso' | 'monitor' | 'chamado' = 'todas';
  carregandoNotificacoes = false;
  salvandoPreferencias = false;
  msgPreferencias = '';
  totalNaoLidas = 0;
  notificacoes: NotificacaoItem[] = [];
  preferenciasNotificacao: NotificacaoPreferencias = {
    ativo: true,
    notificar_novo_acesso: true,
    notificar_troca_monitor: true,
    notificar_novo_chamado: true,
    expirar_apos_horas: 168,
    toast_ativo: true,
    toast_duracao_segundos: 10
  };
  toastAtual: NotificacaoItem | null = null;

  opcoesExpiracao = [
    { label: '24 horas', valor: 24 },
    { label: '3 dias', valor: 72 },
    { label: '7 dias', valor: 168 },
    { label: '30 dias', valor: 720 },
    { label: 'Nunca expirar', valor: null }
  ];

  opcoesDuracaoToast = [
    { label: '5 segundos', valor: 5 },
    { label: '10 segundos', valor: 10 },
    { label: '15 segundos', valor: 15 },
    { label: '30 segundos', valor: 30 },
    { label: 'Ficar até fechar', valor: 0 }
  ];

  get ehAdminOuMaster(): boolean {
    return this.nivelAcesso === 'admin' || this.nivelAcesso === 'superadmin';
  }

  get notificacoesFiltradas(): NotificacaoItem[] {
    if (this.filtroNotificacoes === 'todas') {
      return this.notificacoes;
    }
    return this.notificacoes.filter((n) => n.origem === this.filtroNotificacoes);
  }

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

    // Carrega notificações e atualiza silenciosamente a cada 20 segundos
    this.carregarNotificacoes(false);
    this.subAtualizacaoNotificacoes = this.notificacaoService.aoSolicitarAtualizacao$.subscribe(() => {
      if (this.preferenciasNotificacao.ativo) {
        this.carregarNotificacoes(true);
      }
    });
    this.intervaloNotificacoes = setInterval(() => {
      if (!document.hidden && this.preferenciasNotificacao.ativo) {
        this.carregarNotificacoes(true);
      }
    }, 20000);
  }

  ngOnDestroy() {
    if (this.intervaloNotificacoes) {
      clearInterval(this.intervaloNotificacoes);
    }
    if (this.subAtualizacaoNotificacoes) {
      this.subAtualizacaoNotificacoes.unsubscribe();
    }
    if (this.timerToast) {
      clearTimeout(this.timerToast);
    }
  }

  @HostListener('window:focus')
  onWindowFocus() {
    if (!document.hidden && this.preferenciasNotificacao.ativo) {
      this.carregarNotificacoes(true);
    }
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

  // --- CENTRAL DE NOTIFICAÇÕES (ADMIN+) ---

  carregarNotificacoes(silencioso: boolean = false) {
    if (!silencioso) {
      this.carregandoNotificacoes = true;
    }

    this.notificacaoService.listar().subscribe({
      next: (res) => {
        this.totalNaoLidas = res.total_nao_lidas || 0;
        this.notificacoes = res.notificacoes || [];
        if (res.preferencias) {
          this.preferenciasNotificacao = { ...res.preferencias };
        }
        this.carregandoNotificacoes = false;

        // Detecta alertas novos para exibir toast flutuante (quando habilitado)
        if (this.preferenciasNotificacao.ativo && this.preferenciasNotificacao.toast_ativo) {
          const naoLidas = this.notificacoes.filter((n) => !n.lida);
          const novidade = this.primeiraCargaNotificacoes
            ? (naoLidas.length > 0 ? naoLidas[0] : null)
            : (naoLidas.find((n) => !this.chavesJaVistas.has(n.chave)) || null);

          if (novidade) {
            this.exibirToast(novidade);
          }
        }

        for (const n of this.notificacoes) {
          this.chavesJaVistas.add(n.chave);
        }
        this.primeiraCargaNotificacoes = false;
      },
      error: () => {
        this.carregandoNotificacoes = false;
      }
    });
  }

  private exibirToast(item: NotificacaoItem) {
    if (this.timerToast) {
      clearTimeout(this.timerToast);
      this.timerToast = null;
    }

    this.toastAtual = item;
    const segundos = Number(this.preferenciasNotificacao.toast_duracao_segundos ?? 10);
    if (segundos > 0) {
      this.timerToast = setTimeout(() => {
        this.toastAtual = null;
      }, segundos * 1000);
    }
  }

  fecharToast() {
    if (this.timerToast) {
      clearTimeout(this.timerToast);
      this.timerToast = null;
    }
    this.toastAtual = null;
  }

  alternarPainelNotificacoes(event?: MouseEvent) {
    if (event) {
      event.stopPropagation();
    }
    this.painelNotificacoesAberto = !this.painelNotificacoesAberto;
    this.msgPreferencias = '';
    if (this.painelNotificacoesAberto) {
      this.modoConfigNotificacoes = false;
      this.carregarNotificacoes(true);
    }
  }

  fecharPainelNotificacoes() {
    this.painelNotificacoesAberto = false;
    this.modoConfigNotificacoes = false;
    this.msgPreferencias = '';
  }

  abrirNotificacao(item: NotificacaoItem) {
    if (!item.lida) {
      item.lida = true;
      this.totalNaoLidas = Math.max(0, this.totalNaoLidas - 1);
      this.notificacaoService.marcarLida(item.origem, item.referencia_id, false).subscribe();
    }

    this.fecharPainelNotificacoes();
    this.fecharToast();

    if (item.origem === 'chamado') {
      this.router.navigate(['/chamados']);
      return;
    }

    this.router.navigate(['/equipamentos'], {
      queryParams: {
        abrir_historico: item.equipamento_id,
        aba_historico: item.aba_destino
      }
    });
  }

  dispensarNotificacao(item: NotificacaoItem, event: MouseEvent) {
    event.stopPropagation();
    const estavaNaoLida = !item.lida;
    this.notificacoes = this.notificacoes.filter((n) => n.chave !== item.chave);
    if (estavaNaoLida) {
      this.totalNaoLidas = Math.max(0, this.totalNaoLidas - 1);
    }
    this.notificacaoService.marcarLida(item.origem, item.referencia_id, true).subscribe();
  }

  marcarTodasLidas() {
    if (this.totalNaoLidas === 0) return;
    this.notificacaoService.marcarTodasLidas().subscribe({
      next: () => {
        this.notificacoes = this.notificacoes.map((n) => ({ ...n, lida: true }));
        this.totalNaoLidas = 0;
        this.fecharToast();
      }
    });
  }

  salvarPreferenciasNotificacao() {
    this.salvandoPreferencias = true;
    this.msgPreferencias = '';

    const payload: Partial<NotificacaoPreferencias> = {
      ativo: this.preferenciasNotificacao.ativo,
      notificar_novo_acesso: this.preferenciasNotificacao.notificar_novo_acesso,
      notificar_troca_monitor: this.preferenciasNotificacao.notificar_troca_monitor,
      notificar_novo_chamado: this.preferenciasNotificacao.notificar_novo_chamado,
      expirar_apos_horas: this.preferenciasNotificacao.expirar_apos_horas === null
        ? null
        : Number(this.preferenciasNotificacao.expirar_apos_horas),
      toast_ativo: this.preferenciasNotificacao.toast_ativo,
      toast_duracao_segundos: Number(this.preferenciasNotificacao.toast_duracao_segundos)
    };

    this.notificacaoService.atualizarPreferencias(payload).subscribe({
      next: (res) => {
        this.salvandoPreferencias = false;
        if (res.preferencias) {
          this.preferenciasNotificacao = { ...res.preferencias };
        }
        if (!this.preferenciasNotificacao.ativo || !this.preferenciasNotificacao.toast_ativo) {
          this.fecharToast();
        }
        this.msgPreferencias = 'Configurações salvas!';
        this.carregarNotificacoes(true);
        setTimeout(() => {
          this.msgPreferencias = '';
        }, 2500);
      },
      error: () => {
        this.salvandoPreferencias = false;
        this.msgPreferencias = 'Erro ao salvar configurações.';
      }
    });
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
    if (this.painelNotificacoesAberto) {
      this.fecharPainelNotificacoes();
      return;
    }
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
