import { Component, HostListener, OnDestroy, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { EquipamentoService } from '../../services/equipamento.service';

type TipoMovimentacaoForm = 'transferencia' | 'manutencao' | 'retorno' | 'baixa';
type CategoriaEquipamento = 'computador' | 'monitor' | 'periferico' | 'rede_impressao' | 'outro';

interface SolicitanteDetalhado {
  nome: string;
  email: string | null;
  setor: string | null;
}

@Component({
  selector: 'app-equipamentos',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './equipamentos.html'
})
export class EquipamentosComponent implements OnInit, OnDestroy {
  private equipamentoService = inject(EquipamentoService);
  private route = inject(ActivatedRoute);
  private router = inject(Router);
  private intervaloAtualizacao: ReturnType<typeof setInterval> | null = null;

  equipamentos: any[] = [];
  totalAtivos = 0;
  totalManutencao = 0;
  totalTransferidos = 0;
  totalEstoque = 0;
  totalInativos = 0;
  totalGeral = 0;

  mensagemSucesso = '';

  // Categorias dinâmicas do almoxarifado
  readonly categoriasCadastro: {
    id: CategoriaEquipamento;
    label: string;
    subtitulo: string;
    tiposSugeridos: string[];
  }[] = [
    {
      id: 'computador',
      label: 'Computador',
      subtitulo: 'Notebook, Desktop, Mini PC',
      tiposSugeridos: ['Notebook', 'Desktop', 'Mini PC', 'Workstation', 'All-in-One', 'Servidor']
    },
    {
      id: 'monitor',
      label: 'Monitor',
      subtitulo: 'Telas e displays',
      tiposSugeridos: ['Monitor']
    },
    {
      id: 'periferico',
      label: 'Periférico',
      subtitulo: 'Mouse, teclado, headset...',
      tiposSugeridos: [
        'Mouse',
        'Teclado',
        'Kit Teclado e Mouse',
        'Headset',
        'Webcam',
        'Dock Station',
        'Carregador / Fonte',
        'Cabo / Adaptador',
        'Hub USB',
        'Suporte',
        'Nobreak',
        'Estabilizador'
      ]
    },
    {
      id: 'rede_impressao',
      label: 'Impressora / Rede',
      subtitulo: 'Impressora, scanner, switch',
      tiposSugeridos: ['Impressora', 'Multifuncional', 'Scanner', 'Switch', 'Roteador', 'Access Point', 'Telefone IP']
    },
    {
      id: 'outro',
      label: 'Outro Item',
      subtitulo: 'Demais itens do almoxarifado',
      tiposSugeridos: ['Outro']
    }
  ];

  // Modal de Criar / Editar
  mostrarModal = false;
  salvandoCadastro = false;
  erroCadastro = '';
  equipamentoAtual: any = {};

  // Modal de Especificações Técnicas
  mostrarModalDetalhes = false;
  carregandoDetalhes = false;
  equipamentoDetalhes: any = null;
  abaPerifericoDetalhes: 'periferico' | 'rede' | 'integrado' | 'sistema' = 'periferico';
  buscaPerifericoDetalhes = '';
  buscaSoftwareDetalhes = '';

  // Abas de Categoria da Tela de Equipamentos
  abaCategoria: 'todos' | 'computadores' | 'monitores_desktops' | 'perifericos' = 'todos';
  contagensAbas = {
    todos: 0,
    computadores: 0,
    monitores_desktops: 0,
    perifericos: 0
  };

  // Aba Monitores (exclusivo Desktops)
  carregandoMonitores = false;
  monitoresDesktops: any[] = [];
  paginaMonitores = 1;
  itensPorPaginaMonitores = 15;
  totalPaginasMonitores = 1;
  totalRegistrosMonitores = 0;
  setoresMonitores: string[] = [];
  resumoMonitores = {
    total_monitores: 0,
    monitores_desktops: 0,
    monitores_notebooks_externos: 0,
    telas_integradas_notebooks: 0,
    total_desktops: 0,
    desktops_com_1: 0,
    desktops_com_2: 0,
    desktops_com_3_mais: 0,
    desktops_sem_monitor: 0,
    total_notebooks: 0,
    notebooks_com_externo: 0
  };
  filtrosMonitores: {
    busca: string;
    setor: string;
    qtd_monitores: string;
    tipo_equipamento: 'todos' | 'desktop' | 'notebook';
    origem_tela: 'externos' | 'integrada' | 'todos';
  } = {
    busca: '',
    setor: '',
    qtd_monitores: '',
    tipo_equipamento: 'todos',
    origem_tela: 'externos'
  };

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
  solicitantesDetalhados: SolicitanteDetalhado[] = [];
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
    solicitante_email: string;
    categoria: string;
    motivo: string;
    status_transferencia: 'Transferido' | 'Ativo' | 'Em Estoque';
    quantidade: number;
  } = {
    tipo: 'transferencia',
    setor_destino: '',
    solicitante_nome: '',
    solicitante_email: '',
    categoria: '',
    motivo: '',
    status_transferencia: 'Transferido',
    quantidade: 1
  };

  // Modal de Histórico / Logs da Máquina (Acessos, Monitores e Movimentações)
  mostrarModalHistorico = false;
  carregandoHistorico = false;
  salvandoUsuarioPrincipal = false;
  erroHistorico = '';
  sucessoHistorico = '';
  abaHistorico: 'acessos' | 'monitores' | 'movimentacoes' = 'acessos';
  equipamentoHistorico: any = null;
  usuarioPrincipalHistorico: any = null;
  ultimoAcessoHistorico: any = null;
  historicoAcessos: any[] = [];
  historicoMonitores: any[] = [];
  monitoresAtuaisHistorico: any[] = [];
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
  setoresDisponiveis: { nome: string; total: number }[] = [];

  filtros = {
    nome: '',
    usuario: '',
    numero_patrimonio: '',
    setor: '',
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

    // Abertura direta do modal de Histórico a partir de uma Notificação Admin
    this.route.queryParams.subscribe((params) => {
      const idHistorico = Number(params['abrir_historico']);
      if (idHistorico > 0 && this.ehAdminOuMaster) {
        const abaParam = params['aba_historico'];
        const aba: 'acessos' | 'monitores' | 'movimentacoes' =
          abaParam === 'monitores' || abaParam === 'movimentacoes' ? abaParam : 'acessos';
        this.abrirHistorico({ id: idHistorico }, aba);
        this.router.navigate([], {
          relativeTo: this.route,
          queryParams: {},
          replaceUrl: true
        });
      }
    });

    // Atualização automática silenciosa a cada 20s (pausa enquanto modais ou menus estiverem abertos)
    this.intervaloAtualizacao = setInterval(() => {
      if (this.podeAtualizarSilenciosamente()) {
        if (this.abaCategoria === 'monitores_desktops') {
          this.carregarMonitoresDesktops(true);
        } else {
          this.carregarDados();
        }
      }
    }, 20000);
  }

  ngOnDestroy() {
    if (this.intervaloAtualizacao) {
      clearInterval(this.intervaloAtualizacao);
    }
  }

  private podeAtualizarSilenciosamente(): boolean {
    return !document.hidden
      && !this.mostrarModal
      && !this.mostrarModalMovimentacao
      && !this.mostrarModalDetalhes
      && !this.mostrarModalHistorico
      && !this.menuAbertoItem;
  }

  @HostListener('window:focus')
  onWindowFocus() {
    if (this.podeAtualizarSilenciosamente()) {
      if (this.abaCategoria === 'monitores_desktops') {
        this.carregarMonitoresDesktops(true);
      } else {
        this.carregarDados();
      }
    }
  }

  alternarPainelResumo() {
    this.painelResumoAberto = !this.painelResumoAberto;
  }

  carregarDados() {
    const filtrosComAba = {
      ...this.filtros,
      aba: this.abaCategoria === 'monitores_desktops' ? 'todos' : this.abaCategoria
    };

    this.equipamentoService.listar(this.paginaAtual, this.itensPorPagina, filtrosComAba).subscribe({
      next: (resposta) => {
        this.equipamentos = resposta.paginacao.data;
        this.paginaAtual = resposta.paginacao.current_page;
        this.totalPaginas = resposta.paginacao.last_page;
        this.tiposDisponiveis = resposta.tipos || [];
        this.setoresDisponiveis = resposta.setores || [];

        if (resposta.contagens_abas) {
          this.contagensAbas = resposta.contagens_abas;
        }

        this.totalGeral = resposta.resumo.total;
        this.totalAtivos = resposta.resumo.ativos;
        this.totalManutencao = resposta.resumo.manutencao;
        this.totalTransferidos = resposta.resumo.transferidos || 0;
        this.totalEstoque = resposta.resumo.estoque || 0;
        this.totalInativos =
          resposta.resumo.inativos ??
          Math.max(0, this.totalGeral - this.totalAtivos - this.totalManutencao - this.totalTransferidos - this.totalEstoque);
      }
    });
  }

  trocarAbaCategoria(aba: 'todos' | 'computadores' | 'monitores_desktops' | 'perifericos') {
    if (this.abaCategoria === aba) {
      return;
    }
    this.abaCategoria = aba;
    this.fecharMenuAcoes();

    if (aba === 'monitores_desktops') {
      this.paginaMonitores = 1;
      this.carregarMonitoresDesktops();
    } else {
      this.paginaAtual = 1;
      this.carregarDados();
    }
  }

  carregarMonitoresDesktops(silencioso: boolean = false) {
    if (!silencioso) {
      this.carregandoMonitores = true;
    }
    this.equipamentoService
      .listarMonitoresDesktops(this.paginaMonitores, this.itensPorPaginaMonitores, this.filtrosMonitores)
      .subscribe({
        next: (res) => {
          const pag = res.paginacao;
          this.monitoresDesktops = pag?.data || [];
          this.paginaMonitores = pag?.current_page || 1;
          this.totalPaginasMonitores = pag?.last_page || 1;
          this.totalRegistrosMonitores = pag?.total || 0;
          this.setoresMonitores = res.setores || [];
          if (res.resumo) {
            this.resumoMonitores = res.resumo;
            this.contagensAbas.monitores_desktops = res.resumo.total_monitores ?? this.contagensAbas.monitores_desktops;
          }
          this.carregandoMonitores = false;
        },
        error: () => {
          this.carregandoMonitores = false;
        }
      });
  }

  aplicarFiltrosMonitores() {
    this.paginaMonitores = 1;
    this.carregarMonitoresDesktops();
  }

  limparFiltrosMonitores() {
    this.filtrosMonitores = {
      busca: '',
      setor: '',
      qtd_monitores: '',
      tipo_equipamento: 'todos',
      origem_tela: 'externos'
    };
    this.aplicarFiltrosMonitores();
  }

  filtrarQtdMonitoresCard(qtd: string) {
    this.filtrosMonitores.qtd_monitores = this.filtrosMonitores.qtd_monitores === qtd ? '' : qtd;
    this.aplicarFiltrosMonitores();
  }

  filtrarCardMonitores(tipo: 'todos' | 'desktop' | 'notebook', origem: 'externos' | 'integrada' | 'todos', qtd: string = '') {
    this.filtrosMonitores.tipo_equipamento = tipo;
    this.filtrosMonitores.origem_tela = origem;
    this.filtrosMonitores.qtd_monitores = qtd;
    this.aplicarFiltrosMonitores();
  }

  contarMonitoresExternos(item: any): number {
    const lista = item?.monitores || [];
    return lista.filter((m: any) => !m.eh_tela_integrada).length;
  }

  mudarPaginaMonitores(novaPagina: number) {
    if (novaPagina >= 1 && novaPagina <= this.totalPaginasMonitores) {
      this.paginaMonitores = novaPagina;
      this.carregarMonitoresDesktops();
    }
  }

  abrirDetalhesDesktopPorId(desktopId: number) {
    if (!desktopId) return;
    this.equipamentoDetalhes = { id: desktopId, nome: 'Carregando...', tipo: 'Desktop' };
    this.buscaPerifericoDetalhes = '';
    this.buscaSoftwareDetalhes = '';
    this.mostrarModalDetalhes = true;
    this.carregandoDetalhes = true;

    this.equipamentoService.obterDetalhes(desktopId).subscribe({
      next: (detalhado) => {
        this.equipamentoDetalhes = detalhado;
        this.carregandoDetalhes = false;
      },
      error: () => {
        this.carregandoDetalhes = false;
      }
    });
  }

  carregarOpcoesMovimentacao() {
    this.equipamentoService.listarOpcoesMovimentacao().subscribe({
      next: (opcoes) => {
        this.setoresSugeridos = opcoes.setores || [];
        this.solicitantesSugeridos = opcoes.solicitantes || [];
        this.solicitantesDetalhados = opcoes.solicitantes_detalhados || [];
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
    this.filtros = { nome: '', usuario: '', numero_patrimonio: '', setor: '', tipo: '', status: '' };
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

  // --- HELPERS DE CATEGORIA, ESTOQUE HÍBRIDO E DETALHES ---

  inferirCategoria(item?: any): CategoriaEquipamento {
    const cat = item?.categoria;
    if (cat === 'computador' || cat === 'monitor' || cat === 'periferico' || cat === 'rede_impressao' || cat === 'outro') {
      return cat;
    }

    const tipo = (item?.tipo || '').toLowerCase();
    if (/notebook|desktop|computador|workstation|servidor|mini\s*pc|all-in-one|\bpc\b|cpu/.test(tipo)) {
      return 'computador';
    }
    if (/monitor|tela|display/.test(tipo)) {
      return 'monitor';
    }
    if (/impressora|scanner|multifuncional|switch|roteador|access\s*point|telefone|rede|modem/.test(tipo)) {
      return 'rede_impressao';
    }
    if (/mouse|teclado|headset|fone|webcam|dock|carregador|fonte|cabo|adaptador|hub|suporte|nobreak|estabilizador|perif/.test(tipo)) {
      return 'periferico';
    }

    return item?.id ? 'computador' : 'computador';
  }

  rotuloCategoria(cat?: string, tipo?: string): string {
    const resolvida = this.inferirCategoria({ categoria: cat, tipo });
    const encontrada = this.categoriasCadastro.find(c => c.id === resolvida);
    return encontrada ? encontrada.label : 'Equipamento';
  }

  getTiposParaCategoria(cat: CategoriaEquipamento): string[] {
    const base = this.categoriasCadastro.find(c => c.id === cat)?.tiposSugeridos || [];
    const extrasDaBase = this.tiposDisponiveis.filter(t => this.inferirCategoria({ tipo: t }) === cat);
    return Array.from(new Set([...extrasDaBase, ...base]));
  }

  temIdentificadorIndividualCadastro(): boolean {
    return !!(
      this.equipamentoAtual?.numero_patrimonio?.toString().trim() ||
      this.equipamentoAtual?.numero_serie?.toString().trim()
    );
  }

  aoAlterarIdentificadorCadastro() {
    if (this.temIdentificadorIndividualCadastro()) {
      this.equipamentoAtual.quantidade = 1;
    }
  }

  aoSelecionarCategoria(cat: CategoriaEquipamento) {
    const anterior = this.equipamentoAtual.categoria;
    this.equipamentoAtual.categoria = cat;

    if (anterior !== cat) {
      const tiposDaNova = this.getTiposParaCategoria(cat);
      if (!this.equipamentoAtual.id && (!this.equipamentoAtual.tipo || !tiposDaNova.includes(this.equipamentoAtual.tipo))) {
        this.equipamentoAtual.tipo = tiposDaNova[0] || '';
      }
    }
  }

  private buscarSolicitantePorNome(nome: string): SolicitanteDetalhado | undefined {
    const alvo = (nome || '').trim().toLowerCase();
    if (!alvo) return undefined;
    return this.solicitantesDetalhados.find(s => s.nome.toLowerCase() === alvo);
  }

  aoAlterarSolicitanteMovimentacao() {
    const encontrado = this.buscarSolicitantePorNome(this.movimentacaoForm.solicitante_nome);
    if (encontrado) {
      if (encontrado.email) {
        this.movimentacaoForm.solicitante_email = encontrado.email;
      }
      if (this.movimentacaoForm.tipo === 'transferencia' && encontrado.setor && !this.movimentacaoForm.setor_destino) {
        this.movimentacaoForm.setor_destino = encontrado.setor;
      }
    }
  }

  aoAlterarStatusTransferencia() {
    if (this.movimentacaoForm.status_transferencia === 'Em Estoque') {
      if (!this.movimentacaoForm.setor_destino || this.movimentacaoForm.setor_destino === this.equipamentoMovimentacao?.setor) {
        this.movimentacaoForm.setor_destino = 'Almoxarifado';
      }
      this.movimentacaoForm.solicitante_nome = '';
      this.movimentacaoForm.solicitante_email = '';
    }
  }

  itensDetalhesAlmoxarifado(detalhes: Record<string, any> | null | undefined): { rotulo: string; valor: string }[] {
    if (!detalhes || typeof detalhes !== 'object') return [];
    const mapaRotulos: Record<string, string> = {
      marca_modelo: 'Marca / Modelo',
      polegadas: 'Tamanho (Polegadas)',
      resolucao: 'Resolução',
      entradas: 'Entradas / Conexões',
      conexao: 'Tipo de Conexão',
      ip_rede: 'IP / Endereço de Rede',
      conectividade: 'Conectividade',
      observacoes: 'Observações'
    };

    return Object.entries(detalhes)
      .filter(([, valor]) => valor !== null && valor !== undefined && String(valor).trim() !== '')
      .map(([chave, valor]) => ({
        rotulo: mapaRotulos[chave] || chave,
        valor: String(valor)
      }));
  }

  temEspecificacoesHardware(esp: any): boolean {
    if (!esp) return false;
    return !!(
      esp.processador ||
      esp.ram_total ||
      esp.bios ||
      esp.slots_memoria ||
      esp.placas_video ||
      esp.discos_fisicos ||
      esp.particoes_logicas
    );
  }

  // --- MODAL CRIAR / EDITAR ---

  get ehAdminOuMaster(): boolean {
    return this.nivelAcesso === 'admin' || this.nivelAcesso === 'superadmin';
  }

  get ehMaster(): boolean {
    return this.nivelAcesso === 'superadmin';
  }

  abrirModal(item?: any) {
    if (!item && !this.ehAdminOuMaster) {
      return;
    }

    this.erroCadastro = '';
    this.salvandoCadastro = false;
    this.carregarOpcoesMovimentacao();

    if (item) {
      const cat = this.inferirCategoria(item);
      this.equipamentoAtual = {
        id: item.id,
        nome: item.nome || '',
        hostname: item.hostname || '',
        numero_patrimonio: item.numero_patrimonio || '',
        numero_serie: item.numero_serie || '',
        tipo: item.tipo || '',
        categoria: cat,
        status: item.status || 'Ativo',
        setor: item.setor || '',
        quantidade: item.quantidade || 1,
        organizacao_id: item.organizacao_id || 1,
        detalhes_almoxarifado: {
          marca_modelo: item.detalhes_almoxarifado?.marca_modelo || '',
          polegadas: item.detalhes_almoxarifado?.polegadas || '',
          resolucao: item.detalhes_almoxarifado?.resolucao || '',
          entradas: item.detalhes_almoxarifado?.entradas || '',
          conexao: item.detalhes_almoxarifado?.conexao || '',
          ip_rede: item.detalhes_almoxarifado?.ip_rede || '',
          conectividade: item.detalhes_almoxarifado?.conectividade || '',
          observacoes: item.detalhes_almoxarifado?.observacoes || ''
        },
        especificacao: {
          fabricante_modelo: item.especificacao?.fabricante_modelo || '',
          processador: item.especificacao?.processador || '',
          ram_total: item.especificacao?.ram_total || '',
          discos_fisicos: item.especificacao?.discos_fisicos || ''
        },
        motivo: ''
      };
    } else {
      this.equipamentoAtual = {
        nome: '',
        hostname: '',
        numero_patrimonio: '',
        numero_serie: '',
        tipo: 'Notebook',
        categoria: 'computador' as CategoriaEquipamento,
        status: 'Em Estoque',
        setor: 'Almoxarifado',
        quantidade: 1,
        organizacao_id: 1,
        detalhes_almoxarifado: {
          marca_modelo: '',
          polegadas: '',
          resolucao: '',
          entradas: '',
          conexao: '',
          ip_rede: '',
          conectividade: '',
          observacoes: ''
        },
        especificacao: {
          fabricante_modelo: '',
          processador: '',
          ram_total: '',
          discos_fisicos: ''
        },
        motivo: ''
      };
    }

    this.mostrarModal = true;
  }

  fecharModal() {
    this.mostrarModal = false;
    this.equipamentoAtual = {};
    this.erroCadastro = '';
    this.salvandoCadastro = false;
  }

  irParaMovimentacaoDaEdicao() {
    const itemOriginal = this.equipamentos.find(e => e.id === this.equipamentoAtual.id) || { ...this.equipamentoAtual };
    this.fecharModal();
    this.abrirMovimentacao(itemOriginal);
  }

  abrirDetalhes(item: any) {
    this.equipamentoDetalhes = item;
    this.abaPerifericoDetalhes = 'periferico';
    this.buscaPerifericoDetalhes = '';
    this.buscaSoftwareDetalhes = '';
    this.mostrarModalDetalhes = true;
    this.carregandoDetalhes = true;

    if (item?.id) {
      this.equipamentoService.obterDetalhes(item.id).subscribe({
        next: (detalhado) => {
          if (this.mostrarModalDetalhes && this.equipamentoDetalhes?.id === item.id) {
            this.equipamentoDetalhes = detalhado;
          }
          this.carregandoDetalhes = false;
        },
        error: () => {
          this.carregandoDetalhes = false;
        }
      });
    } else {
      this.carregandoDetalhes = false;
    }
  }

  fecharDetalhes() {
    this.mostrarModalDetalhes = false;
    this.equipamentoDetalhes = null;
    this.carregandoDetalhes = false;
    this.abaPerifericoDetalhes = 'periferico';
    this.buscaPerifericoDetalhes = '';
    this.buscaSoftwareDetalhes = '';
  }

  get contagemPerifericosPorGrupo(): { periferico: number; rede: number; integrado: number; sistema: number } {
    const lista = this.equipamentoDetalhes?.especificacao?.perifericos_conectados || [];
    const cont = { periferico: 0, rede: 0, integrado: 0, sistema: 0 };
    for (const p of lista) {
      const g = (p.grupo || 'periferico') as keyof typeof cont;
      if (g in cont) {
        cont[g]++;
      } else {
        cont.periferico++;
      }
    }
    return cont;
  }

  get perifericosDetalhesFiltrados(): any[] {
    const lista = this.equipamentoDetalhes?.especificacao?.perifericos_conectados || [];
    const termo = this.buscaPerifericoDetalhes.trim().toLowerCase();
    return lista.filter((p: any) => {
      const grupo = p.grupo || 'periferico';
      if (grupo !== this.abaPerifericoDetalhes) return false;
      if (!termo) return true;
      return `${p.categoria_amigavel || ''} ${p.categoria || ''} ${p.nome || ''} ${p.status || ''}`
        .toLowerCase()
        .includes(termo);
    });
  }

  classeBadgePeriferico(per: any): string {
    const grupo = per?.grupo || 'periferico';
    const cat = (per?.categoria_amigavel || '').toLowerCase();
    if (grupo === 'rede') {
      return 'bg-amber-50 border-amber-200 text-amber-800';
    }
    if (grupo === 'integrado') {
      return 'bg-slate-100 border-slate-200 text-slate-700';
    }
    if (grupo === 'sistema') {
      return 'bg-gray-100 border-gray-200 text-gray-500';
    }
    if (cat.includes('bluetooth')) {
      return 'bg-sky-50 border-sky-200 text-sky-800';
    }
    if (cat.includes('token') || cat.includes('biom')) {
      return 'bg-indigo-50 border-indigo-200 text-indigo-800';
    }
    return 'bg-emerald-50 border-emerald-200 text-emerald-800';
  }

  get softwaresDetalhesFiltrados(): any[] {
    const lista = this.equipamentoDetalhes?.especificacao?.softwares_instalados || [];
    const termo = this.buscaSoftwareDetalhes.trim().toLowerCase();
    if (!termo) return lista;
    return lista.filter((s: any) =>
      `${s.nome || ''} ${s.versao || ''} ${s.fabricante || ''}`.toLowerCase().includes(termo)
    );
  }

  salvar() {
    this.erroCadastro = '';

    if (!this.equipamentoAtual.nome?.trim()) {
      this.erroCadastro = 'Informe o nome ou modelo do equipamento/item.';
      return;
    }

    if (!this.equipamentoAtual.tipo?.trim()) {
      this.erroCadastro = 'Selecione ou informe o tipo do item.';
      return;
    }

    const cat: CategoriaEquipamento = this.equipamentoAtual.categoria || 'computador';
    const quantidadeFinal = this.temIdentificadorIndividualCadastro()
      ? 1
      : Math.max(1, Number(this.equipamentoAtual.quantidade) || 1);

    // Monta detalhes específicos da categoria selecionada
    const d = this.equipamentoAtual.detalhes_almoxarifado || {};
    const detalhesLimpos: Record<string, string> = {};
    if (cat === 'monitor') {
      if (d.marca_modelo?.trim()) detalhesLimpos['marca_modelo'] = d.marca_modelo.trim();
      if (d.polegadas?.trim()) detalhesLimpos['polegadas'] = d.polegadas.trim();
      if (d.resolucao?.trim()) detalhesLimpos['resolucao'] = d.resolucao.trim();
      if (d.entradas?.trim()) detalhesLimpos['entradas'] = d.entradas.trim();
    } else if (cat === 'periferico') {
      if (d.marca_modelo?.trim()) detalhesLimpos['marca_modelo'] = d.marca_modelo.trim();
      if (d.conexao?.trim()) detalhesLimpos['conexao'] = d.conexao.trim();
    } else if (cat === 'rede_impressao') {
      if (d.marca_modelo?.trim()) detalhesLimpos['marca_modelo'] = d.marca_modelo.trim();
      if (d.ip_rede?.trim()) detalhesLimpos['ip_rede'] = d.ip_rede.trim();
      if (d.conectividade?.trim()) detalhesLimpos['conectividade'] = d.conectividade.trim();
    } else if (cat === 'outro') {
      if (d.marca_modelo?.trim()) detalhesLimpos['marca_modelo'] = d.marca_modelo.trim();
    }
    if (d.observacoes?.trim()) {
      detalhesLimpos['observacoes'] = d.observacoes.trim();
    }

    const payloadBase: any = {
      nome: this.equipamentoAtual.nome.trim(),
      hostname: cat === 'computador' || cat === 'rede_impressao' ? (this.equipamentoAtual.hostname?.trim() || null) : null,
      numero_patrimonio: this.equipamentoAtual.numero_patrimonio?.trim() || null,
      numero_serie: this.equipamentoAtual.numero_serie?.trim() || null,
      tipo: this.equipamentoAtual.tipo.trim(),
      categoria: cat,
      quantidade: quantidadeFinal,
      detalhes_almoxarifado: Object.keys(detalhesLimpos).length > 0 ? detalhesLimpos : null,
      organizacao_id: this.equipamentoAtual.organizacao_id || 1
    };

    if (cat === 'computador') {
      const esp = this.equipamentoAtual.especificacao || {};
      payloadBase.especificacao = {
        fabricante_modelo: esp.fabricante_modelo?.trim() || null,
        processador: esp.processador?.trim() || null,
        ram_total: esp.ram_total?.trim() || null,
        discos_fisicos: esp.discos_fisicos?.trim() || null
      };
    }

    this.salvandoCadastro = true;

    if (this.equipamentoAtual.id) {
      this.equipamentoService.atualizar(this.equipamentoAtual.id, payloadBase).subscribe({
        next: () => {
          this.salvandoCadastro = false;
          this.carregarDados();
          this.carregarOpcoesMovimentacao();
          this.fecharModal();
          this.exibirSucesso('Dados cadastrais atualizados com sucesso!');
        },
        error: (err) => {
          this.salvandoCadastro = false;
          this.erroCadastro = err.error?.message || 'Erro ao salvar. Verifique os dados informados.';
        }
      });
    } else {
      const payloadNovo = {
        ...payloadBase,
        status: this.equipamentoAtual.status || 'Em Estoque',
        setor: this.equipamentoAtual.setor?.trim() || 'Almoxarifado',
        motivo: this.equipamentoAtual.motivo?.trim() || null
      };

      this.equipamentoService.criar(payloadNovo).subscribe({
        next: () => {
          this.salvandoCadastro = false;
          this.carregarDados();
          this.carregarOpcoesMovimentacao();
          this.fecharModal();
          this.exibirSucesso('Item cadastrado no inventário/almoxarifado com sucesso!');
        },
        error: (err) => {
          this.salvandoCadastro = false;
          this.erroCadastro = err.error?.message || 'Erro ao cadastrar. Verifique os dados informados.';
        }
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

  ehLoteMovimentacao(): boolean {
    const eq = this.equipamentoMovimentacao;
    if (!eq) return false;
    return (eq.quantidade || 1) > 1 && !eq.numero_patrimonio && !eq.numero_serie;
  }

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
      solicitante_email: item?.especificacao?.usuario_email || '',
      categoria: '',
      motivo: '',
      status_transferencia: item?.status === 'Em Estoque' ? 'Ativo' : 'Transferido',
      quantidade: 1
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
    this.movimentacaoForm.quantidade = 1;

    if (item.status === 'Em Estoque') {
      this.movimentacaoForm.status_transferencia = 'Ativo';
    }
    if (!this.movimentacaoForm.solicitante_nome && item.especificacao?.usuario_nome) {
      this.movimentacaoForm.solicitante_nome = item.especificacao.usuario_nome;
    }
    if (!this.movimentacaoForm.solicitante_email && item.especificacao?.usuario_email) {
      this.movimentacaoForm.solicitante_email = item.especificacao.usuario_email;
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

    if (this.ehLoteMovimentacao()) {
      const disponivel = this.equipamentoMovimentacao.quantidade || 1;
      const qtd = Number(this.movimentacaoForm.quantidade) || 1;
      if (qtd < 1 || qtd > disponivel) {
        this.erroMovimentacao = `Informe uma quantidade entre 1 e ${disponivel}.`;
        return;
      }
    }

    const payload: any = {
      equipamento_id: this.equipamentoMovimentacao.id,
      tipo: this.movimentacaoForm.tipo,
      solicitante_nome: this.movimentacaoForm.solicitante_nome?.trim() || null,
      solicitante_email: this.movimentacaoForm.solicitante_email?.trim() || null,
      motivo: this.movimentacaoForm.motivo?.trim() || null
    };

    if (this.ehLoteMovimentacao()) {
      payload.quantidade = Number(this.movimentacaoForm.quantidade) || 1;
    }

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
      next: (res) => {
        this.salvandoMovimentacao = false;
        this.fecharMovimentacao();
        this.carregarDados();
        this.carregarOpcoesMovimentacao();
        this.exibirSucesso(res?.message || 'Movimentação registrada e equipamento atualizado com sucesso!');
      },
      error: (err) => {
        this.salvandoMovimentacao = false;
        this.erroMovimentacao = err.error?.message || 'Erro ao registrar a movimentação. Verifique os campos.';
      }
    });
  }

  // --- HISTÓRICO / LOGS POR EQUIPAMENTO ---

  abrirHistorico(item: any, abaInicial: 'acessos' | 'monitores' | 'movimentacoes' = 'acessos') {
    this.equipamentoHistorico = item;
    this.abaHistorico = abaInicial;
    this.erroHistorico = '';
    this.sucessoHistorico = '';
    this.usuarioPrincipalHistorico = null;
    this.ultimoAcessoHistorico = null;
    this.historicoAcessos = [];
    this.historicoMonitores = [];
    this.monitoresAtuaisHistorico = [];
    this.historicoMovimentacoes = [];
    this.mostrarModalHistorico = true;
    this.carregandoHistorico = true;

    this.equipamentoService.listarMovimentacoesEquipamento(item.id).subscribe({
      next: (res) => {
        if (res.equipamento) {
          this.equipamentoHistorico = res.equipamento;
        }
        this.usuarioPrincipalHistorico = res.usuario_principal || null;
        this.ultimoAcessoHistorico = res.ultimo_acesso || null;
        this.historicoAcessos = res.acesso_logs || [];
        this.historicoMonitores = res.monitor_logs || [];
        this.monitoresAtuaisHistorico = res.monitores_atuais || [];
        this.historicoMovimentacoes = res.movimentacoes || [];
        this.carregandoHistorico = false;
      },
      error: () => {
        this.erroHistorico = 'Não foi possível carregar o histórico desta máquina.';
        this.carregandoHistorico = false;
      }
    });
  }

  fecharHistorico() {
    this.mostrarModalHistorico = false;
    this.equipamentoHistorico = null;
    this.usuarioPrincipalHistorico = null;
    this.ultimoAcessoHistorico = null;
    this.historicoAcessos = [];
    this.historicoMonitores = [];
    this.monitoresAtuaisHistorico = [];
    this.historicoMovimentacoes = [];
    this.erroHistorico = '';
    this.sucessoHistorico = '';
  }

  ehMesmoUsuarioPrincipalHistorico(log: any): boolean {
    const p = this.usuarioPrincipalHistorico;
    if (!p || !log) return false;
    const pLogin = (p.login || '').trim().toLowerCase();
    const lLogin = (log.usuario_login || '').trim().toLowerCase();
    if (pLogin && lLogin) return pLogin === lLogin;

    const pEmail = (p.email || '').trim().toLowerCase();
    const lEmail = (log.usuario_email || '').trim().toLowerCase();
    if (pEmail && lEmail) return pEmail === lEmail;

    const pNome = (p.nome || '').trim().toLowerCase();
    const lNome = (log.usuario_nome || '').trim().toLowerCase();
    return !!pNome && !!lNome && pNome === lNome;
  }

  promoverUsuarioPrincipal(origem: { acesso_log_id?: number; usuario_login?: string; usuario_nome?: string; usuario_email?: string; usuario_cargo?: string }) {
    if (!this.equipamentoHistorico?.id || this.salvandoUsuarioPrincipal) return;
    const rotulo = origem.usuario_nome || origem.usuario_login || 'este usuário';
    if (!confirm(`Definir "${rotulo}" como o Usuário Principal desta máquina?`)) {
      return;
    }

    this.salvandoUsuarioPrincipal = true;
    this.erroHistorico = '';
    this.sucessoHistorico = '';

    this.equipamentoService.definirUsuarioPrincipal(this.equipamentoHistorico.id, origem).subscribe({
      next: (res) => {
        this.salvandoUsuarioPrincipal = false;
        this.usuarioPrincipalHistorico = res.usuario_principal || this.usuarioPrincipalHistorico;
        this.ultimoAcessoHistorico = res.ultimo_acesso || this.ultimoAcessoHistorico;
        this.historicoAcessos = res.acesso_logs || this.historicoAcessos;
        this.sucessoHistorico = res.message || 'Usuário principal atualizado com sucesso!';
        this.carregarDados();
      },
      error: (err) => {
        this.salvandoUsuarioPrincipal = false;
        this.erroHistorico = err.error?.message || 'Erro ao definir o usuário principal.';
      }
    });
  }

  formatarMonitorHistorico(mon: any): string {
    if (!mon) return '—';
    const nome = [mon.fabricante, mon.modelo].filter(Boolean).join(' ').trim()
      || (mon.eh_tela_integrada ? 'Tela Integrada' : 'Monitor');
    const serial = mon.numero_serie && mon.numero_serie !== '0' ? ` • Serial: ${mon.numero_serie}` : '';
    return `${nome}${serial}`;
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
    const alturaEstimada = this.ehAdminOuMaster ? 220 : 140;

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
