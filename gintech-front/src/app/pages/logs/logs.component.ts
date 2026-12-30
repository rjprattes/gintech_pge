import { Component, HostListener, OnDestroy, OnInit } from '@angular/core';
import { EquipamentoService } from '../../services/equipamento.service';
import { CommonModule } from '@angular/common';

type CategoriaAuditoria = 'todos' | 'equipamentos' | 'sistema';

@Component({
  selector: 'app-logs',
  templateUrl: './logs.component.html',
  standalone: true,
  imports: [CommonModule],
})
export class LogsComponent implements OnInit, OnDestroy {
  private intervaloAtualizacao: ReturnType<typeof setInterval> | null = null;
  logs: any[] = [];
  categoriaAtual: CategoriaAuditoria = 'todos';
  totais = { todos: 0, equipamentos: 0, sistema: 0 };
  paginaAtual = 1;
  totalPaginas = 1;
  carregando = false;
  restaurandoId: number | null = null;
  mensagemSucesso = '';
  mensagemErro = '';

  constructor(private equipamentoService: EquipamentoService) {}

  ngOnInit() {
    this.carregarLogs();

    this.intervaloAtualizacao = setInterval(() => {
      if (!document.hidden && this.restaurandoId === null) {
        this.carregarLogs(true);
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
    if (!document.hidden && this.restaurandoId === null) {
      this.carregarLogs(true);
    }
  }

  selecionarCategoria(categoria: CategoriaAuditoria) {
    if (this.categoriaAtual === categoria) {
      return;
    }
    this.categoriaAtual = categoria;
    this.paginaAtual = 1;
    this.carregarLogs();
  }

  carregarLogs(silencioso: boolean = false) {
    if (!silencioso) {
      this.carregando = true;
    }
    this.equipamentoService.listarLogs(this.paginaAtual, this.categoriaAtual).subscribe({
      next: (resposta) => {
        this.logs = resposta.data || [];
        this.paginaAtual = resposta.current_page || 1;
        this.totalPaginas = resposta.last_page || 1;
        if (resposta.totais) {
          this.totais = resposta.totais;
        }
        this.carregando = false;
      },
      error: (err) => {
        console.error('Erro ao buscar logs', err);
        this.carregando = false;
      }
    });
  }

  mudarPagina(novaPagina: number) {
    if (novaPagina >= 1 && novaPagina <= this.totalPaginas) {
      this.paginaAtual = novaPagina;
      this.carregarLogs();
    }
  }

  classeBadgeAcao(tipoNome: string | undefined): string {
    switch (tipoNome) {
      case 'Transferência':
        return 'bg-blue-100 text-blue-800';
      case 'Manutenção':
        return 'bg-yellow-100 text-yellow-800';
      case 'Retorno / Reativação':
      case 'Cadastro Inicial':
        return 'bg-green-100 text-green-800';
      case 'Restauração':
        return 'bg-emerald-100 text-emerald-800';
      case 'Baixa / Inativação':
      case 'Exclusão':
        return 'bg-red-100 text-red-800';
      case 'Alteração de Senha':
      case 'Redefinição de Senha':
        return 'bg-amber-100 text-amber-900';
      case 'Revogação de Sessões':
        return 'bg-rose-100 text-rose-800';
      case 'Criação de Usuário':
      case 'Edição de Usuário':
        return 'bg-purple-100 text-purple-800';
      case 'Login Break-Glass (Nível 100)':
      case 'Gestão Master (Nível 100)':
        return 'bg-amber-100 text-amber-950 border border-amber-400';
      case 'Login':
        return 'bg-sky-100 text-sky-800';
      default:
        return 'bg-gray-100 text-gray-800';
    }
  }

  reverterExclusao(equipamento: any) {
    if (!equipamento?.id || this.restaurandoId === equipamento.id) {
      return;
    }

    const identificador = equipamento.hostname || equipamento.nome || `#${equipamento.id}`;
    if (!confirm(`Deseja reverter a exclusão e restaurar o equipamento "${identificador}" para o inventário?`)) {
      return;
    }

    this.mensagemErro = '';
    this.mensagemSucesso = '';
    this.restaurandoId = equipamento.id;

    this.equipamentoService.restaurar(equipamento.id).subscribe({
      next: (res) => {
        this.restaurandoId = null;
        this.exibirSucesso(res?.message || `Equipamento "${identificador}" restaurado com sucesso!`);
        this.paginaAtual = 1;
        this.carregarLogs();
      },
      error: (err) => {
        this.restaurandoId = null;
        this.mensagemErro = err.error?.message || 'Erro ao restaurar o equipamento.';
      }
    });
  }

  private exibirSucesso(mensagem: string) {
    this.mensagemSucesso = mensagem;
    setTimeout(() => {
      if (this.mensagemSucesso === mensagem) {
        this.mensagemSucesso = '';
      }
    }, 5000);
  }
}
