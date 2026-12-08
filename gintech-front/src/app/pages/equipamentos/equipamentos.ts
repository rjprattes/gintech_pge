import { Component, HostListener, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { EquipamentoService } from '../../services/equipamento.service';

type TipoMovimentacaoForm = 'transferencia' | 'manutencao' | 'retorno' | 'baixa';

@Component({
  selector: 'app-equipamentos',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './equipamentos.html'
})
export class EquipamentosComponent implements OnInit {
  private equipamentoService = inject(EquipamentoService);

  equipamentos: any[] = [];
  totalAtivos = 0;
  totalManutencao = 0;
  totalTransferidos = 0;
  totalGeral = 0;

  mensagemSucesso = '';

  // Modal de Criar / Editar
  mostrarModal = false;
  equipamentoAtual: any = {};

  // Modal de Especificações Técnicas
  mostrarModalDetalhes = false;
  equipamentoDetalhes: any = null;

  // Modal de Registrar Movimentação
  mostrarModalMovimentacao = false;
  salvandoMovimentacao = false;
  erroMovimentacao = '';
  equipamentoMovimentacao: any = null;
  equipamentoTravado = false;
  termoBuscaEquipamento = '';
  resultadosBuscaEquipamento: any[] = [];
  buscandoEquipamento = false;

  setoresSugeridos: string[] = [];
  solicitantesSugeridos: string[] = [];
  categoriasManutencao: string[] = [
    'Hardware',
    'Software / SO',
    'Rede / Conectividade',
    'Periférico',
    'Preventiva / Limpeza',
    'Outro'
  ];
  motivosBaixa: string[] = [
    'Obsoleto',
    'Defeito Irreparável',
    'Extravio / Furto',
    'Recolhimento / Doação',
    'Outro'
  ];

  movimentacaoForm: {
    tipo: TipoMovimentacaoForm;
    setor_destino: string;
    solicitante_nome: string;
    categoria: string;
    motivo: string;
    status_transferencia: 'Transferido' | 'Ativo';
  } = {
    tipo: 'transferencia',
    setor_destino: '',
    solicitante_nome: '',
    categoria: '',
    motivo: '',
    status_transferencia: 'Transferido'
  };

  // Modal de Histórico de Movimentações (Logs do Equipamento)
  mostrarModalHistorico = false;
  carregandoHistorico = false;
  equipamentoHistorico: any = null;
  historicoMovimentacoes: any[] = [];

  // Menu Dropdown de Ações (3 pontos)
  menuAbertoItem: any = null;
  menuPosicao = { top: 0, left: 0 };

  // Painel Lateral de Resumo (ocultação automática em telas menores/divididas)
  private readonly BREAKPOINT_RESUMO = 1280;
  telaCompactaResumo = false;
  painelResumoAberto = true;

  paginaAtual = 1;
  itensPorPagina = 15;
  totalPaginas = 1;
  opcoesPorPagina = [15, 20, 50, 100];
  perfilId: number = 2;
  nivelAcesso: string = '';

  tiposDisponiveis: string[] = [];

  filtros = {
    nome: '',
    usuario: '',
    numero_patrimonio: '',
    tipo: '',
    status: ''
  };

  ngOnInit() {
    const funcionario = JSON.parse(localStorage.getItem('funcionario') || '{}');
    this.perfilId = funcionario.perfil_id || 2;
    this.nivelAcesso = funcionario.nivel_acesso || 'operador';

    this.telaCompactaResumo = window.innerWidth < this.BREAKPOINT_RESUMO;
    this.painelResumoAberto = !this.telaCompactaResumo;

    this.carregarDados();
    this.carregarOpcoesMovimentacao();
  }

  alternarPainelResumo() {
    this.painelResumoAberto = !this.painelResumoAberto;
  }

  carregarDados() {
    this.equipamentoService.listar(this.paginaAtual, this.itensPorPagina, this.filtros).subscribe({
      next: (resposta) => {
        this.equipamentos = resposta.paginacao.data;
        this.paginaAtual = resposta.paginacao.current_page;
        this.totalPaginas = resposta.paginacao.last_page;
        this.tiposDisponiveis = resposta.tipos || [];

        this.totalGeral = resposta.resumo.total;
        this.totalAtivos = resposta.resumo.ativos;
        this.totalManutencao = resposta.resumo.manutencao;
        this.totalTransferidos = resposta.resumo.transferidos || 0;
      }
    });
  }

  carregarOpcoesMovimentacao() {
    this.equipamentoService.listarOpcoesMovimentacao().subscribe({
      next: (opcoes) => {
        this.setoresSugeridos = opcoes.setores || [];
        this.solicitantesSugeridos = opcoes.solicitantes || [];
        if (opcoes.categorias_manutencao?.length) {
          this.categoriasManutencao = opcoes.categorias_manutencao;
        }
        if (opcoes.motivos_baixa?.length) {
          this.motivosBaixa = opcoes.motivos_baixa;
        }
      },
      error: () => {
        // Mantém os padrões locais caso a busca de sugestões falhe
      }
    });
  }

  exibirSucesso(mensagem: string) {
    this.mensagemSucesso = mensagem;
    setTimeout(() => {
      if (this.mensagemSucesso === mensagem) {
        this.mensagemSucesso = '';
      }
    }, 4500);
  }

  aplicarFiltros() {
    this.paginaAtual = 1;
    this.carregarDados();
  }

  limparFiltros() {
    this.filtros = { nome: '', usuario: '', numero_patrimonio: '', tipo: '', status: '' };
    this.aplicarFiltros();
  }

  mudarPagina(novaPagina: number) {
    if (novaPagina >= 1 && novaPagina <= this.totalPaginas) {
      this.paginaAtual = novaPagina;
      this.carregarDados();
    }
  }

  mudarLimite() {
    this.paginaAtual = 1;
    this.carregarDados();
  }

  abrirModal(item?: any) {
    this.equipamentoAtual = item ? { ...item } : { status: 'Ativo' };
    this.mostrarModal = true;
  }

  fecharModal() {
    this.mostrarModal = false;
    this.equipamentoAtual = {};
  }

  irParaMovimentacaoDaEdicao() {
    const item = { ...this.equipamentoAtual };
    this.fecharModal();
    this.abrirMovimentacao(item);
  }

  abrirDetalhes(item: any) {
    this.equipamentoDetalhes = item;
    this.mostrarModalDetalhes = true;
  }

  fecharDetalhes() {
    this.mostrarModalDetalhes = false;
    this.equipamentoDetalhes = null;
  }

  salvar() {
    if (this.equipamentoAtual.id) {
      const payloadCadastral = {
        nome: this.equipamentoAtual.nome,
        hostname: this.equipamentoAtual.hostname,
        numero_patrimonio: this.equipamentoAtual.numero_patrimonio,
        numero_serie: this.equipamentoAtual.numero_serie,
        tipo: this.equipamentoAtual.tipo,
        organizacao_id: this.equipamentoAtual.organizacao_id || 1
      };

      this.equipamentoService.atualizar(this.equipamentoAtual.id, payloadCadastral).subscribe({
        next: () => {
          this.carregarDados();
          this.fecharModal();
          this.exibirSucesso('Dados cadastrais atualizados com sucesso!');
        },
        error: (err) => alert('Erro ao salvar: ' + (err.error?.message || 'Verifique os dados'))
      });
    } else {
      const payloadNovo = {
        ...this.equipamentoAtual,
        organizacao_id: 1
      };

      this.equipamentoService.criar(payloadNovo).subscribe({
        next: () => {
          this.carregarDados();
          this.carregarOpcoesMovimentacao();
          this.fecharModal();
          this.exibirSucesso('Equipamento cadastrado com sucesso!');
        },
        error: (err) => alert('Erro ao salvar: ' + (err.error?.message || 'Verifique os dados'))
      });
    }
  }

  excluir(id: number) {
    if (confirm('Tem a certeza que deseja excluir este equipamento?')) {
      this.equipamentoService.excluir(id).subscribe({
        next: () => this.carregarDados(),
        error: () => alert('Erro ao excluir.')
      });
    }
  }

  // --- FLUXO DE MOVIMENTAÇÕES ---

  abrirMovimentacao(item?: any) {
    this.erroMovimentacao = '';
    this.salvandoMovimentacao = false;
    this.termoBuscaEquipamento = '';
    this.resultadosBuscaEquipamento = [];
    this.carregarOpcoesMovimentacao();

    const tipoInicial: TipoMovimentacaoForm =
      item && (item.status === 'Em Manutenção' || item.status === 'Inativo')
        ? 'retorno'
        : 'transferencia';

    this.equipamentoMovimentacao = item ? { ...item } : null;
    this.equipamentoTravado = !!item;

    this.movimentacaoForm = {
      tipo: tipoInicial,
      setor_destino: tipoInicial === 'retorno' ? (item?.setor || '') : '',
      solicitante_nome: item?.especificacao?.usuario_nome || '',
      categoria: '',
      motivo: '',
      status_transferencia: 'Transferido'
    };

    this.mostrarModalMovimentacao = true;
  }

  fecharMovimentacao() {
    this.mostrarModalMovimentacao = false;
    this.equipamentoMovimentacao = null;
    this.equipamentoTravado = false;
    this.termoBuscaEquipamento = '';
    this.resultadosBuscaEquipamento = [];
    this.erroMovimentacao = '';
  }

  buscarEquipamentoParaMovimentacao() {
    const termo = this.termoBuscaEquipamento.trim();
    if (termo.length < 2) {
      this.resultadosBuscaEquipamento = [];
      return;
    }

    this.buscandoEquipamento = true;
    this.equipamentoService.buscarRapido(termo).subscribe({
      next: (res) => {
        this.resultadosBuscaEquipamento = res.paginacao?.data || [];
        this.buscandoEquipamento = false;
      },
      error: () => {
        this.buscandoEquipamento = false;
      }
    });
  }

  selecionarEquipamentoMovimentacao(item: any) {
    this.equipamentoMovimentacao = item;
    this.resultadosBuscaEquipamento = [];
    this.termoBuscaEquipamento = '';
    this.erroMovimentacao = '';

    if (!this.movimentacaoForm.solicitante_nome && item.especificacao?.usuario_nome) {
      this.movimentacaoForm.solicitante_nome = item.especificacao.usuario_nome;
    }
    if (this.movimentacaoForm.tipo === 'retorno' && !this.movimentacaoForm.setor_destino) {
      this.movimentacaoForm.setor_destino = item.setor || '';
    }
  }

  limparEquipamentoMovimentacao() {
    this.equipamentoMovimentacao = null;
    this.termoBuscaEquipamento = '';
    this.resultadosBuscaEquipamento = [];
  }

  selecionarTipoMovimentacao(tipo: TipoMovimentacaoForm) {
    this.movimentacaoForm.tipo = tipo;
    this.movimentacaoForm.categoria = '';
    this.erroMovimentacao = '';

    if (tipo === 'retorno' && this.equipamentoMovimentacao?.setor) {
      this.movimentacaoForm.setor_destino = this.equipamentoMovimentacao.setor;
    } else if (tipo === 'transferencia') {
      this.movimentacaoForm.setor_destino = '';
    }
  }

  salvarMovimentacao() {
    this.erroMovimentacao = '';

    if (!this.equipamentoMovimentacao?.id) {
      this.erroMovimentacao = 'Selecione um equipamento antes de registrar a movimentação.';
      return;
    }

    if (this.movimentacaoForm.tipo === 'transferencia' && !this.movimentacaoForm.setor_destino.trim()) {
      this.erroMovimentacao = 'Informe o setor de destino para a transferência.';
      return;
    }

    if ((this.movimentacaoForm.tipo === 'manutencao' || this.movimentacaoForm.tipo === 'baixa') && !this.movimentacaoForm.categoria) {
      this.erroMovimentacao = this.movimentacaoForm.tipo === 'manutencao'
        ? 'Selecione a categoria do problema.'
        : 'Selecione o motivo da baixa.';
      return;
    }

    const payload: any = {
      equipamento_id: this.equipamentoMovimentacao.id,
      tipo: this.movimentacaoForm.tipo,
      solicitante_nome: this.movimentacaoForm.solicitante_nome?.trim() || null,
      motivo: this.movimentacaoForm.motivo?.trim() || null
    };

    if (this.movimentacaoForm.tipo === 'transferencia') {
      payload.setor_destino = this.movimentacaoForm.setor_destino.trim();
      payload.status_transferencia = this.movimentacaoForm.status_transferencia;
    } else if (this.movimentacaoForm.tipo === 'retorno') {
      payload.setor_destino = this.movimentacaoForm.setor_destino?.trim() || null;
    } else if (this.movimentacaoForm.tipo === 'manutencao' || this.movimentacaoForm.tipo === 'baixa') {
      payload.categoria = this.movimentacaoForm.categoria;
    }

    this.salvandoMovimentacao = true;
    this.equipamentoService.registrarMovimentacao(payload).subscribe({
      next: () => {
        this.salvandoMovimentacao = false;
        this.fecharMovimentacao();
        this.carregarDados();
        this.carregarOpcoesMovimentacao();
        this.exibirSucesso('Movimentação registrada e equipamento atualizado com sucesso!');
      },
      error: (err) => {
        this.salvandoMovimentacao = false;
        this.erroMovimentacao = err.error?.message || 'Erro ao registrar a movimentação. Verifique os campos.';
      }
    });
  }

  // --- HISTÓRICO / LOGS POR EQUIPAMENTO ---

  abrirHistorico(item: any) {
    this.equipamentoHistorico = item;
    this.historicoMovimentacoes = [];
    this.mostrarModalHistorico = true;
    this.carregandoHistorico = true;

    this.equipamentoService.listarMovimentacoesEquipamento(item.id).subscribe({
      next: (res) => {
        this.historicoMovimentacoes = res.movimentacoes || [];
        this.carregandoHistorico = false;
      },
      error: () => {
        this.carregandoHistorico = false;
      }
    });
  }

  fecharHistorico() {
    this.mostrarModalHistorico = false;
    this.equipamentoHistorico = null;
    this.historicoMovimentacoes = [];
  }

  // --- MENU DROPDOWN DE AÇÕES ---

  alternarMenuAcoes(item: any, event: MouseEvent) {
    event.stopPropagation();

    if (this.menuAbertoItem?.id === item.id) {
      this.fecharMenuAcoes();
      return;
    }

    const botao = event.currentTarget as HTMLElement;
    const rect = botao.getBoundingClientRect();
    const larguraMenu = 224;
    const alturaEstimada = this.nivelAcesso === 'admin' ? 220 : 140;

    const left = Math.max(8, rect.right - larguraMenu);
    const abrirParaCima = rect.bottom + alturaEstimada + 8 > window.innerHeight;
    const top = abrirParaCima
      ? Math.max(8, rect.top - alturaEstimada - 4)
      : rect.bottom + 6;

    this.menuPosicao = { top, left };
    this.menuAbertoItem = item;
  }

  fecharMenuAcoes() {
    this.menuAbertoItem = null;
  }

  @HostListener('document:keydown.escape')
  onEscape() {
    if (this.menuAbertoItem) {
      this.fecharMenuAcoes();
    }
  }

  @HostListener('window:resize')
  onResize() {
    if (this.menuAbertoItem) {
      this.fecharMenuAcoes();
    }

    const eraCompacta = this.telaCompactaResumo;
    this.telaCompactaResumo = window.innerWidth < this.BREAKPOINT_RESUMO;

    if (this.telaCompactaResumo && !eraCompacta) {
      this.painelResumoAberto = false;
    } else if (!this.telaCompactaResumo && eraCompacta) {
      this.painelResumoAberto = true;
    }
  }
}
