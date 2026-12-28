import { Component, HostListener, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { AdminService } from '../../services/admin.service';

@Component({
  selector: 'app-admin',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './admin.component.html'
})
export class AdminComponent implements OnInit {
  private adminService = inject(AdminService);

  usuarioLogadoId: number | null = null;
  usuarioLogadoNivel: string = 'admin';
  abaAtiva: 'usuarios' | 'atividades' | 'uptime' = 'usuarios';

  mensagemSucesso = '';
  mensagemErro = '';

  // --- ABA USUÁRIOS ---
  carregandoUsuarios = false;
  usuarios: any[] = [];
  unidades: any[] = [];
  setores: string[] = [];
  cargos: string[] = [];
  setorSelecionado = '';
  outroSetor = '';
  resumo = {
    total_usuarios: 0,
    ativos: 0,
    bloqueados_inativos: 0,
    admins: 0,
    operadores: 0,
    sessoes_ativas: 0,
    acoes_30_dias: 0
  };

  filtrosUsuarios = {
    busca: '',
    nivel_acesso: '',
    situacao: ''
  };

  // Menu flutuante 3 pontos
  menuAbertoUsuario: any = null;
  menuPosicao = { top: 0, left: 0 };

  // Modal Criar / Editar Usuário
  mostrarModalUsuario = false;
  salvandoUsuario = false;
  erroModalUsuario = '';
  cpfOriginalEdicao = '';
  usuarioForm: any = {};

  // Modal Redefinir Senha
  mostrarModalSenha = false;
  salvandoSenha = false;
  erroModalSenha = '';
  usuarioSenhaAlvo: any = null;
  novaSenha = '';
  confirmarNovaSenha = '';
  revogarSessoesAoTrocarSenha = true;

  // Modal Histórico Individual do Usuário
  mostrarModalHistorico = false;
  carregandoHistoricoUsuario = false;
  usuarioHistorico: any = null;
  resumoHistoricoUsuario: any = null;
  atividadesDoUsuario: any[] = [];

  // --- ABA ATIVIDADES GERAIS ---
  carregandoAtividades = false;
  atividades: any[] = [];
  paginaAtividades = 1;
  totalPaginasAtividades = 1;
  totalRegistrosAtividades = 0;

  topOperadores: any[] = [];
  topSolicitantes: any[] = [];
  opcoesUsuariosFiltro: any[] = [];
  opcoesTiposFiltro: any[] = [];

  filtrosAtividades = {
    usuario_id: '',
    solicitante: '',
    tipo_id: '',
    equipamento: '',
    data_inicio: '',
    data_fim: ''
  };

  // --- ABA SAÚDE & UPTIME DAS MÁQUINAS ---
  carregandoUptime = false;
  maquinasUptime: any[] = [];
  paginaUptime = 1;
  totalPaginasUptime = 1;
  totalRegistrosUptime = 0;
  setoresUptime: string[] = [];
  resumoUptime = {
    total_monitoradas: 0,
    criticos: 0,
    atencao: 0,
    coleta_desatualizada: 0,
    saudaveis: 0,
    maior_uptime_minutos: 0
  };

  filtrosUptime = {
    busca: '',
    setor: '',
    classificacao: '',
    ordem: 'uptime_desc'
  };
  verificandoAtividadeIds: Record<number, boolean> = {};
  resultadosAtividade: Record<number, { online: boolean; latencia_ms: number | null; detalhe: string; verificado_em: string }> = {};
  verificandoPaginaUptime = false;

  ngOnInit() {
    const func = JSON.parse(localStorage.getItem('funcionario') || '{}');
    this.usuarioLogadoId = func?.id ?? null;
    this.usuarioLogadoNivel = func?.nivel_acesso || 'admin';

    this.carregarUsuarios();
    this.carregarAtividades();
    this.carregarUptime();
  }

  podeGerenciarUsuario(u: any): boolean {
    if (!u) return false;
    return u.nivel_acesso !== 'superadmin' || this.usuarioLogadoNivel === 'superadmin';
  }

  rotuloNivel(nivel: string | undefined): string {
    if (nivel === 'superadmin') return 'Master (Nível 100)';
    if (nivel === 'admin') return 'Administrador';
    return 'Operador';
  }

  cpfValido(cpf: string | null | undefined): boolean {
    const digitos = String(cpf || '').replace(/\D/g, '');
    if (digitos.length !== 11 || /^(\d)\1{10}$/.test(digitos)) {
      return false;
    }
    for (let t = 9; t < 11; t++) {
      let soma = 0;
      for (let i = 0; i < t; i++) {
        soma += Number(digitos[i]) * ((t + 1) - i);
      }
      const digito = ((10 * soma) % 11) % 10;
      if (Number(digitos[t]) !== digito) {
        return false;
      }
    }
    return true;
  }

  get statusCpfFormulario(): 'vazio' | 'incompleto' | 'valido' | 'invalido' | 'legado' {
    const digitos = String(this.usuarioForm?.cpf || '').replace(/\D/g, '');
    if (!digitos) return 'vazio';
    if (digitos.length < 11) return 'incompleto';
    if (this.cpfValido(digitos)) return 'valido';
    if (this.usuarioForm?.id && digitos === this.cpfOriginalEdicao) return 'legado';
    return 'invalido';
  }

  exibirSucesso(msg: string) {
    this.mensagemErro = '';
    this.mensagemSucesso = msg;
    setTimeout(() => {
      if (this.mensagemSucesso === msg) {
        this.mensagemSucesso = '';
      }
    }, 5000);
  }

  exibirErro(msg: string) {
    this.mensagemSucesso = '';
    this.mensagemErro = msg;
  }

  trocarAba(aba: 'usuarios' | 'atividades' | 'uptime') {
    this.abaAtiva = aba;
    this.fecharMenuUsuario();
    if (aba === 'atividades' && this.atividades.length === 0) {
      this.carregarAtividades();
    } else if (aba === 'uptime' && this.maquinasUptime.length === 0) {
      this.carregarUptime();
    }
  }

  atualizarTudo() {
    this.carregarUsuarios();
    this.carregarAtividades();
    this.carregarUptime();
  }

  // --- USUÁRIOS ---

  carregarUsuarios() {
    this.carregandoUsuarios = true;
    this.adminService.listarUsuarios(this.filtrosUsuarios).subscribe({
      next: (res) => {
        this.usuarios = res.usuarios || [];
        this.unidades = res.unidades || [];
        this.setores = res.setores || [];
        this.cargos = res.cargos || [];
        if (res.resumo) {
          this.resumo = res.resumo;
        }
        this.carregandoUsuarios = false;
      },
      error: (err) => {
        this.carregandoUsuarios = false;
        this.exibirErro(err.error?.message || 'Erro ao carregar lista de usuários.');
      }
    });
  }

  limparFiltrosUsuarios() {
    this.filtrosUsuarios = { busca: '', nivel_acesso: '', situacao: '' };
    this.carregarUsuarios();
  }

  formatarCpf(cpf: string | null): string {
    if (!cpf) return '—';
    const digitos = cpf.replace(/\D/g, '');
    if (digitos.length !== 11) return cpf;
    return digitos.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
  }

  abrirModalNovoUsuario() {
    this.erroModalUsuario = '';
    this.salvandoUsuario = false;
    this.cpfOriginalEdicao = '';
    this.setorSelecionado = '';
    this.outroSetor = '';
    this.usuarioForm = {
      id: null,
      nome: '',
      cpf: '',
      email: '',
      unidade_id: this.unidades[0]?.id || 1,
      setor: '',
      cargo: '',
      tipo_usuario: 'TI',
      nivel_acesso: 'operador',
      situacao: 'ativo',
      senha: ''
    };
    this.mostrarModalUsuario = true;
  }

  abrirModalEditarUsuario(usuario: any) {
    this.erroModalUsuario = '';
    this.salvandoUsuario = false;
    this.cpfOriginalEdicao = String(usuario.cpf || '').replace(/\D/g, '');
    const setorAtual = (usuario.setor || '').trim();
    if (!setorAtual) {
      this.setorSelecionado = '';
      this.outroSetor = '';
    } else if (this.setores.includes(setorAtual)) {
      this.setorSelecionado = setorAtual;
      this.outroSetor = '';
    } else {
      this.setorSelecionado = '__OUTRO__';
      this.outroSetor = setorAtual;
    }

    this.usuarioForm = {
      id: usuario.id,
      nome: usuario.nome || '',
      cpf: usuario.cpf || '',
      email: usuario.email || '',
      unidade_id: usuario.unidade_id || (this.unidades[0]?.id || 1),
      setor: setorAtual,
      cargo: usuario.cargo || '',
      tipo_usuario: usuario.tipo_usuario || 'TI',
      nivel_acesso: usuario.nivel_acesso || 'operador',
      situacao: usuario.situacao || 'ativo'
    };
    this.mostrarModalUsuario = true;
  }

  fecharModalUsuario() {
    this.mostrarModalUsuario = false;
    this.erroModalUsuario = '';
    this.setorSelecionado = '';
    this.outroSetor = '';
    this.usuarioForm = {};
  }

  salvarUsuario() {
    this.erroModalUsuario = '';
    const cpfLimpo = String(this.usuarioForm.cpf || '').replace(/\D/g, '');
    const setorFinal = this.setorSelecionado === '__OUTRO__'
      ? this.outroSetor.trim()
      : this.setorSelecionado.trim();

    if (!this.usuarioForm.nome?.trim()) {
      this.erroModalUsuario = 'Informe o nome completo do usuário.';
      return;
    }
    if (cpfLimpo.length !== 11) {
      this.erroModalUsuario = 'O CPF deve conter exatamente 11 dígitos.';
      return;
    }
    const cpfAlteradoNaEdicao = !this.usuarioForm.id || cpfLimpo !== this.cpfOriginalEdicao;
    if (cpfAlteradoNaEdicao && !this.cpfValido(cpfLimpo)) {
      this.erroModalUsuario = 'O CPF informado é inválido. Verifique os dígitos.';
      return;
    }
    if (this.setorSelecionado === '__OUTRO__' && !setorFinal) {
      this.erroModalUsuario = 'Digite o nome do setor.';
      return;
    }
    if (!this.usuarioForm.id && (!this.usuarioForm.senha || this.usuarioForm.senha.length < 6)) {
      this.erroModalUsuario = 'Defina uma senha inicial com pelo menos 6 caracteres.';
      return;
    }

    const payload: any = {
      nome: this.usuarioForm.nome.trim(),
      cpf: cpfLimpo,
      email: this.usuarioForm.email?.trim() || null,
      unidade_id: Number(this.usuarioForm.unidade_id || this.unidades[0]?.id || 1),
      setor: setorFinal || null,
      cargo: this.usuarioForm.cargo?.trim() || null,
      tipo_usuario: this.usuarioForm.tipo_usuario,
      situacao: this.usuarioForm.situacao
    };

    if (this.usuarioForm.nivel_acesso !== 'superadmin') {
      payload.nivel_acesso = this.usuarioForm.nivel_acesso;
    }

    if (!this.usuarioForm.id) {
      payload.senha = this.usuarioForm.senha;
    }

    this.salvandoUsuario = true;
    const req = this.usuarioForm.id
      ? this.adminService.atualizarUsuario(this.usuarioForm.id, payload)
      : this.adminService.criarUsuario(payload);

    req.subscribe({
      next: (res) => {
        this.salvandoUsuario = false;
        this.fecharModalUsuario();
        this.carregarUsuarios();
        this.carregarAtividades();
        this.exibirSucesso(res.message || 'Usuário salvo com sucesso!');
      },
      error: (err) => {
        this.salvandoUsuario = false;
        const errosValidacao = err.error?.errors
          ? Object.values(err.error.errors).flat().join(' ')
          : null;
        this.erroModalUsuario = errosValidacao || err.error?.message || 'Erro ao salvar usuário.';
      }
    });
  }

  alternarBloqueioUsuario(usuario: any) {
    const bloquear = usuario.situacao === 'ativo';
    const novaSituacao = bloquear ? 'bloqueado' : 'ativo';
    const texto = bloquear
      ? `Deseja BLOQUEAR o acesso de ${usuario.nome}? Todas as sessões ativas serão encerradas imediatamente.`
      : `Deseja REATIVAR o acesso de ${usuario.nome}?`;

    if (!confirm(texto)) return;

    this.adminService.atualizarUsuario(usuario.id, { situacao: novaSituacao }).subscribe({
      next: (res) => {
        this.carregarUsuarios();
        this.exibirSucesso(res.message || 'Situação do usuário atualizada.');
      },
      error: (err) => {
        this.exibirErro(err.error?.message || 'Não foi possível alterar a situação do usuário.');
      }
    });
  }

  abrirModalSenha(usuario: any) {
    this.usuarioSenhaAlvo = usuario;
    this.novaSenha = '';
    this.confirmarNovaSenha = '';
    this.revogarSessoesAoTrocarSenha = true;
    this.erroModalSenha = '';
    this.salvandoSenha = false;
    this.mostrarModalSenha = true;
  }

  fecharModalSenha() {
    this.mostrarModalSenha = false;
    this.usuarioSenhaAlvo = null;
    this.novaSenha = '';
    this.confirmarNovaSenha = '';
    this.erroModalSenha = '';
  }

  salvarNovaSenha() {
    this.erroModalSenha = '';
    if (!this.novaSenha || this.novaSenha.length < 6) {
      this.erroModalSenha = 'A nova senha deve ter no mínimo 6 caracteres.';
      return;
    }
    if (this.novaSenha !== this.confirmarNovaSenha) {
      this.erroModalSenha = 'As senhas digitadas não coincidem.';
      return;
    }

    this.salvandoSenha = true;
    this.adminService.redefinirSenha(
      this.usuarioSenhaAlvo.id,
      this.novaSenha,
      this.revogarSessoesAoTrocarSenha
    ).subscribe({
      next: (res) => {
        this.salvandoSenha = false;
        this.fecharModalSenha();
        this.carregarUsuarios();
        this.exibirSucesso(res.message || 'Senha redefinida com sucesso!');
      },
      error: (err) => {
        this.salvandoSenha = false;
        this.erroModalSenha = err.error?.message || 'Erro ao redefinir a senha.';
      }
    });
  }

  encerrarSessoesUsuario(usuario: any) {
    if (!confirm(`Encerrar todas as sessões ativas de ${usuario.nome}?`)) return;

    this.adminService.revogarSessoes(usuario.id).subscribe({
      next: (res) => {
        this.carregarUsuarios();
        this.exibirSucesso(res.message || 'Sessões encerradas.');
      },
      error: (err) => {
        this.exibirErro(err.error?.message || 'Erro ao encerrar sessões.');
      }
    });
  }

  abrirHistoricoUsuario(usuario: any) {
    this.usuarioHistorico = usuario;
    this.resumoHistoricoUsuario = null;
    this.atividadesDoUsuario = [];
    this.mostrarModalHistorico = true;
    this.carregandoHistoricoUsuario = true;

    this.adminService.listarAtividadesUsuario(usuario.id).subscribe({
      next: (res) => {
        this.usuarioHistorico = res.usuario || usuario;
        this.resumoHistoricoUsuario = res.resumo_usuario || null;
        this.atividadesDoUsuario = res.atividades || [];
        this.carregandoHistoricoUsuario = false;
      },
      error: () => {
        this.carregandoHistoricoUsuario = false;
      }
    });
  }

  fecharHistoricoUsuario() {
    this.mostrarModalHistorico = false;
    this.usuarioHistorico = null;
    this.resumoHistoricoUsuario = null;
    this.atividadesDoUsuario = [];
  }

  // --- ATIVIDADES & SOLICITAÇÕES ---

  carregarAtividades() {
    this.carregandoAtividades = true;
    this.adminService.listarAtividades(this.paginaAtividades, this.filtrosAtividades).subscribe({
      next: (res) => {
        const pag = res.paginacao;
        this.atividades = pag?.data || [];
        this.paginaAtividades = pag?.current_page || 1;
        this.totalPaginasAtividades = pag?.last_page || 1;
        this.totalRegistrosAtividades = pag?.total || 0;

        this.topOperadores = res.destaques?.top_operadores || [];
        this.topSolicitantes = res.destaques?.top_solicitantes || [];
        this.opcoesUsuariosFiltro = res.filtros_opcoes?.usuarios || [];
        this.opcoesTiposFiltro = res.filtros_opcoes?.tipos || [];
        this.carregandoAtividades = false;
      },
      error: (err) => {
        this.carregandoAtividades = false;
        this.exibirErro(err.error?.message || 'Erro ao carregar atividades.');
      }
    });
  }

  aplicarFiltrosAtividades() {
    this.paginaAtividades = 1;
    this.carregarAtividades();
  }

  limparFiltrosAtividades() {
    this.filtrosAtividades = {
      usuario_id: '',
      solicitante: '',
      tipo_id: '',
      equipamento: '',
      data_inicio: '',
      data_fim: ''
    };
    this.aplicarFiltrosAtividades();
  }

  filtrarPorOperadorDestaque(usuarioId: number) {
    this.filtrosAtividades.usuario_id = String(usuarioId);
    this.aplicarFiltrosAtividades();
  }

  filtrarPorSolicitanteDestaque(nome: string) {
    this.filtrosAtividades.solicitante = nome;
    this.aplicarFiltrosAtividades();
  }

  mudarPaginaAtividades(novaPagina: number) {
    if (novaPagina >= 1 && novaPagina <= this.totalPaginasAtividades) {
      this.paginaAtividades = novaPagina;
      this.carregarAtividades();
    }
  }

  // --- SAÚDE & UPTIME DAS MÁQUINAS ---

  carregarUptime() {
    this.carregandoUptime = true;
    this.adminService.listarUptime(this.paginaUptime, this.filtrosUptime).subscribe({
      next: (res) => {
        const pag = res.paginacao;
        this.maquinasUptime = pag?.data || [];
        this.paginaUptime = pag?.current_page || 1;
        this.totalPaginasUptime = pag?.last_page || 1;
        this.totalRegistrosUptime = pag?.total || 0;
        this.setoresUptime = res.setores || [];
        if (res.resumo) {
          this.resumoUptime = res.resumo;
        }
        this.carregandoUptime = false;
      },
      error: (err) => {
        this.carregandoUptime = false;
        this.exibirErro(err.error?.message || 'Erro ao carregar indicadores de uptime.');
      }
    });
  }

  aplicarFiltrosUptime() {
    this.paginaUptime = 1;
    this.carregarUptime();
  }

  limparFiltrosUptime() {
    this.filtrosUptime = {
      busca: '',
      setor: '',
      classificacao: '',
      ordem: 'uptime_desc'
    };
    this.aplicarFiltrosUptime();
  }

  filtrarUptimeCard(classificacao: string) {
    this.filtrosUptime.classificacao = this.filtrosUptime.classificacao === classificacao ? '' : classificacao;
    this.aplicarFiltrosUptime();
  }

  mudarPaginaUptime(novaPagina: number) {
    if (novaPagina >= 1 && novaPagina <= this.totalPaginasUptime) {
      this.paginaUptime = novaPagina;
      this.carregarUptime();
    }
  }

  formatarUptime(minutos: number | null | undefined): string {
    if (minutos === null || minutos === undefined) return '—';
    const dias = Math.floor(minutos / 1440);
    const horas = Math.floor((minutos % 1440) / 60);
    const mins = minutos % 60;
    if (dias > 0) {
      return `${dias}d ${horas}h`;
    }
    if (horas > 0) {
      return `${horas}h ${mins}m`;
    }
    return `${mins}m`;
  }

  textoDiasSemColeta(dias: number | null | undefined): string {
    if (dias === null || dias === undefined) return 'Sem coleta';
    if (dias <= 0) return 'Hoje';
    if (dias === 1) return 'Ontem (1 dia)';
    return `há ${dias} dias`;
  }

  verificarAtividadeMaquina(maquina: any, onFinalizar?: () => void) {
    if (!maquina?.id || this.verificandoAtividadeIds[maquina.id]) {
      onFinalizar?.();
      return;
    }

    const id = maquina.id;
    this.verificandoAtividadeIds[id] = true;

    this.adminService.verificarAtividadeMaquina(id).subscribe({
      next: (res) => {
        this.resultadosAtividade[id] = {
          online: !!res?.online,
          latencia_ms: res?.latencia_ms ?? null,
          detalhe: res?.detalhe || (res?.online ? 'Máquina respondendo na rede.' : 'Sem resposta na rede.'),
          verificado_em: res?.verificado_em || new Date().toISOString()
        };
        this.verificandoAtividadeIds[id] = false;
        onFinalizar?.();
      },
      error: (err) => {
        this.resultadosAtividade[id] = {
          online: false,
          latencia_ms: null,
          detalhe: err.error?.message || 'Não foi possível verificar a atividade desta máquina.',
          verificado_em: new Date().toISOString()
        };
        this.verificandoAtividadeIds[id] = false;
        onFinalizar?.();
      }
    });
  }

  verificarAtividadePaginaAtual() {
    if (this.verificandoPaginaUptime || this.maquinasUptime.length === 0) {
      return;
    }

    this.verificandoPaginaUptime = true;
    const fila = [...this.maquinasUptime];
    const concorrencia = 3;
    let ativos = 0;
    let indice = 0;

    const proximo = () => {
      if (indice >= fila.length && ativos === 0) {
        this.verificandoPaginaUptime = false;
        return;
      }

      while (ativos < concorrencia && indice < fila.length) {
        const alvo = fila[indice++];
        ativos++;
        this.verificarAtividadeMaquina(alvo, () => {
          ativos--;
          proximo();
        });
      }
    };

    proximo();
  }

  // --- MENU DROPDOWN FLUTUANTE ---

  alternarMenuUsuario(usuario: any, event: MouseEvent) {
    event.stopPropagation();

    if (this.menuAbertoUsuario?.id === usuario.id) {
      this.fecharMenuUsuario();
      return;
    }

    const botao = event.currentTarget as HTMLElement;
    const rect = botao.getBoundingClientRect();
    const larguraMenu = 240;
    const alturaEstimada = 235;

    const left = Math.max(8, rect.right - larguraMenu);
    const abrirParaCima = rect.bottom + alturaEstimada + 8 > window.innerHeight;
    const top = abrirParaCima
      ? Math.max(8, rect.top - alturaEstimada - 4)
      : rect.bottom + 6;

    this.menuPosicao = { top, left };
    this.menuAbertoUsuario = usuario;
  }

  fecharMenuUsuario() {
    this.menuAbertoUsuario = null;
  }

  @HostListener('document:keydown.escape')
  onEscape() {
    if (this.menuAbertoUsuario) {
      this.fecharMenuUsuario();
    }
  }

  @HostListener('window:resize')
  onResize() {
    if (this.menuAbertoUsuario) {
      this.fecharMenuUsuario();
    }
  }
}
