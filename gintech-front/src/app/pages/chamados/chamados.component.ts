import { Component, HostListener, OnDestroy, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import {
  ChamadoService,
  ItemSolicitadoChamado,
  SolicitanteChamadoOpcao
} from '../../services/chamado.service';
import { NotificacaoService } from '../../services/notificacao.service';

@Component({
  selector: 'app-chamados',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './chamados.component.html'
})
export class ChamadosComponent implements OnInit, OnDestroy {
  private chamadoService = inject(ChamadoService);
  private notificacaoService = inject(NotificacaoService);
  private intervaloAtualizacao: ReturnType<typeof setInterval> | null = null;

  carregando = false;
  chamados: any[] = [];
  paginaAtual = 1;
  itensPorPagina = 15;
  totalPaginas = 1;
  totalRegistros = 0;

  resumo = {
    total: 0,
    abertos: 0,
    em_atendimento: 0,
    concluidos: 0,
    cancelados: 0,
    urgentes_abertos: 0
  };

  setoresFiltro: { nome: string; total: number }[] = [];
  filtros = {
    busca: '',
    status: '',
    setor: '',
    tipo_solicitacao: '',
    prioridade: ''
  };

  // Opções para abertura de chamado
  solicitantesOpcoes: SolicitanteChamadoOpcao[] = [];
  setoresOpcoes: string[] = [];
  itensCatalogo: string[] = [];
  tiposSolicitacao: string[] = [
    'Solicitação de Equipamento / Periférico',
    'Transferência de Setor',
    'Troca / Substituição',
    'Manutenção / Defeito',
    'Devolução ao Almoxarifado'
  ];

  // Feedback global
  mensagemSucesso = '';
  mensagemErro = '';

  // Modal Novo Chamado
  mostrarModalNovo = false;
  salvandoNovo = false;
  erroNovo = '';
  solicitanteSelecionadoInfo: SolicitanteChamadoOpcao | null = null;
  formNovo: {
    solicitante_nome: string;
    solicitante_email: string;
    solicitante_cargo: string;
    setor_origem: string;
    setor_destino: string;
    tipo_solicitacao: string;
    equipamento_id: number | null;
    prioridade: 'Normal' | 'Urgente';
    motivo: string;
    itens_solicitados: ItemSolicitadoChamado[];
  } = this.criarFormVazio();

  // Modal Detalhes / Atendimento
  mostrarModalDetalhes = false;
  chamadoDetalhes: any = null;
  observacaoResolucao = '';
  atualizandoStatus = false;
  erroStatus = '';

  ngOnInit() {
    this.carregarOpcoes();
    this.carregarChamados();

    // Atualização automática silenciosa a cada 20s (pausa enquanto algum modal estiver aberto ou aba oculta)
    this.intervaloAtualizacao = setInterval(() => {
      if (!document.hidden && !this.mostrarModalNovo && !this.mostrarModalDetalhes) {
        this.carregarChamados(true);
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
    if (!document.hidden && !this.mostrarModalNovo && !this.mostrarModalDetalhes) {
      this.carregarChamados(true);
    }
  }

  private criarFormVazio() {
    return {
      solicitante_nome: '',
      solicitante_email: '',
      solicitante_cargo: '',
      setor_origem: '',
      setor_destino: '',
      tipo_solicitacao: 'Solicitação de Equipamento / Periférico',
      equipamento_id: null as number | null,
      prioridade: 'Normal' as 'Normal' | 'Urgente',
      motivo: '',
      itens_solicitados: [{ item: '', quantidade: 1, detalhe: '' }]
    };
  }

  carregarOpcoes() {
    this.chamadoService.obterOpcoes().subscribe({
      next: (res) => {
        this.solicitantesOpcoes = res.solicitantes || [];
        this.setoresOpcoes = res.setores || [];
        this.itensCatalogo = res.itens_catalogo || [];
        if (res.tipos_solicitacao?.length) {
          this.tiposSolicitacao = res.tipos_solicitacao;
        }
      }
    });
  }

  carregarChamados(silencioso: boolean = false) {
    if (!silencioso) {
      this.carregando = true;
    }
    this.chamadoService.listar(this.paginaAtual, this.itensPorPagina, this.filtros).subscribe({
      next: (res) => {
        const pag = res.paginacao;
        this.chamados = pag?.data || [];
        this.paginaAtual = pag?.current_page || 1;
        this.totalPaginas = pag?.last_page || 1;
        this.totalRegistros = pag?.total || 0;
        if (res.resumo) {
          this.resumo = res.resumo;
        }
        this.setoresFiltro = res.setores || [];
        this.carregando = false;
      },
      error: () => {
        this.carregando = false;
      }
    });
  }

  aplicarFiltros() {
    this.paginaAtual = 1;
    this.carregarChamados();
  }

  limparFiltros() {
    this.filtros = {
      busca: '',
      status: '',
      setor: '',
      tipo_solicitacao: '',
      prioridade: ''
    };
    this.aplicarFiltros();
  }

  filtrarPorCard(status: string, prioridade: string = '') {
    if (this.filtros.status === status && this.filtros.prioridade === prioridade) {
      this.filtros.status = '';
      this.filtros.prioridade = '';
    } else {
      this.filtros.status = status;
      this.filtros.prioridade = prioridade;
    }
    this.aplicarFiltros();
  }

  mudarPagina(novaPagina: number) {
    if (novaPagina >= 1 && novaPagina <= this.totalPaginas) {
      this.paginaAtual = novaPagina;
      this.carregarChamados();
    }
  }

  exibirSucesso(msg: string) {
    this.mensagemSucesso = msg;
    setTimeout(() => {
      if (this.mensagemSucesso === msg) {
        this.mensagemSucesso = '';
      }
    }, 4500);
  }

  // --- NOVO CHAMADO ---

  abrirModalNovo() {
    this.erroNovo = '';
    this.salvandoNovo = false;
    this.solicitanteSelecionadoInfo = null;
    this.formNovo = this.criarFormVazio();
    this.mostrarModalNovo = true;
  }

  fecharModalNovo() {
    this.mostrarModalNovo = false;
    this.erroNovo = '';
    this.solicitanteSelecionadoInfo = null;
  }

  aoAlterarSolicitante() {
    const termo = (this.formNovo.solicitante_nome || '').trim().toLowerCase();
    if (!termo) {
      this.solicitanteSelecionadoInfo = null;
      return;
    }

    const encontrado = this.solicitantesOpcoes.find(
      (s) => s.nome.toLowerCase() === termo || (s.email && s.email.toLowerCase() === termo)
    );

    if (encontrado) {
      this.solicitanteSelecionadoInfo = encontrado;
      this.formNovo.solicitante_nome = encontrado.nome;
      this.formNovo.solicitante_email = encontrado.email || '';
      this.formNovo.solicitante_cargo = encontrado.cargo || '';
      this.formNovo.setor_origem = encontrado.setor || '';
      if (encontrado.equipamentos?.length === 1) {
        this.formNovo.equipamento_id = encontrado.equipamentos[0].id;
      } else {
        this.formNovo.equipamento_id = null;
      }
    } else {
      this.solicitanteSelecionadoInfo = null;
    }
  }

  adicionarItemSolicitado() {
    this.formNovo.itens_solicitados.push({ item: '', quantidade: 1, detalhe: '' });
  }

  removerItemSolicitado(index: number) {
    if (this.formNovo.itens_solicitados.length > 1) {
      this.formNovo.itens_solicitados.splice(index, 1);
    }
  }

  salvarNovoChamado() {
    this.erroNovo = '';

    if (!this.formNovo.solicitante_nome.trim()) {
      this.erroNovo = 'Informe o nome do servidor solicitante.';
      return;
    }

    const itensValidos = this.formNovo.itens_solicitados
      .map((i) => ({
        item: (i.item || '').trim(),
        quantidade: Math.max(1, Number(i.quantidade) || 1),
        detalhe: (i.detalhe || '').trim() || null
      }))
      .filter((i) => i.item !== '');

    if (itensValidos.length === 0) {
      this.erroNovo = 'Selecione ou informe pelo menos um item/equipamento solicitado.';
      return;
    }

    if (!this.formNovo.motivo.trim()) {
      this.erroNovo = 'Descreva o motivo ou detalhes da solicitação.';
      return;
    }

    const payload = {
      solicitante_nome: this.formNovo.solicitante_nome.trim(),
      solicitante_email: this.formNovo.solicitante_email.trim() || null,
      solicitante_cargo: this.formNovo.solicitante_cargo.trim() || null,
      setor_origem: this.formNovo.setor_origem.trim() || null,
      setor_destino: this.formNovo.setor_destino.trim() || null,
      tipo_solicitacao: this.formNovo.tipo_solicitacao,
      equipamento_id: this.formNovo.equipamento_id || null,
      prioridade: this.formNovo.prioridade,
      motivo: this.formNovo.motivo.trim(),
      itens_solicitados: itensValidos
    };

    this.salvandoNovo = true;
    this.chamadoService.criar(payload).subscribe({
      next: (res) => {
        this.salvandoNovo = false;
        this.fecharModalNovo();
        this.carregarChamados();
        this.carregarOpcoes();
        this.notificacaoService.solicitarAtualizacao();
        this.exibirSucesso(res.message || 'Chamado registrado com sucesso!');
      },
      error: (err) => {
        this.salvandoNovo = false;
        this.erroNovo = err.error?.message || 'Não foi possível registrar o chamado. Verifique os campos.';
      }
    });
  }

  // --- DETALHES & ATENDIMENTO ---

  abrirDetalhes(chamado: any) {
    this.chamadoDetalhes = chamado;
    this.observacaoResolucao = chamado.observacao_resolucao || '';
    this.erroStatus = '';
    this.atualizandoStatus = false;
    this.mostrarModalDetalhes = true;
  }

  fecharDetalhes() {
    this.mostrarModalDetalhes = false;
    this.chamadoDetalhes = null;
    this.observacaoResolucao = '';
    this.erroStatus = '';
  }

  alterarStatusChamado(chamado: any, novoStatus: 'Aberto' | 'Em Atendimento' | 'Concluído' | 'Cancelado', obs?: string) {
    if (!chamado?.id || this.atualizandoStatus) return;

    if (novoStatus === 'Cancelado' && !confirm(`Confirmar o cancelamento do chamado ${chamado.numero_protocolo}?`)) {
      return;
    }

    this.atualizandoStatus = true;
    this.erroStatus = '';

    this.chamadoService.atualizarStatus(chamado.id, novoStatus, obs ?? this.observacaoResolucao).subscribe({
      next: (res) => {
        this.atualizandoStatus = false;
        if (this.chamadoDetalhes?.id === chamado.id && res.chamado) {
          this.chamadoDetalhes = res.chamado;
          this.observacaoResolucao = res.chamado.observacao_resolucao || '';
        }
        this.carregarChamados();
        this.notificacaoService.solicitarAtualizacao();
        this.exibirSucesso(res.message || 'Status do chamado atualizado!');
      },
      error: (err) => {
        this.atualizandoStatus = false;
        this.erroStatus = err.error?.message || 'Erro ao atualizar o status do chamado.';
      }
    });
  }

  classeStatus(status: string): string {
    switch (status) {
      case 'Aberto':
        return 'bg-amber-100 text-amber-900 border border-amber-200';
      case 'Em Atendimento':
        return 'bg-blue-100 text-blue-800 border border-blue-200';
      case 'Concluído':
        return 'bg-emerald-100 text-emerald-800 border border-emerald-200';
      case 'Cancelado':
        return 'bg-gray-200 text-gray-700 border border-gray-300';
      default:
        return 'bg-gray-100 text-gray-700';
    }
  }
}
