import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { EquipamentoService } from '../../services/equipamento.service';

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

  // Modal de Criar / Editar
  mostrarModal = false;
  equipamentoAtual: any = {};

  // Modal de Especificações Técnicas
  mostrarModalDetalhes = false;
  equipamentoDetalhes: any = null;

  paginaAtual = 1;
  itensPorPagina = 15;
  totalPaginas = 1;
  opcoesPorPagina = [15, 20, 50, 100];
  perfilId: number = 2;
  nivelAcesso: string = '';

  filtros = {
    nome: '',
    numero_patrimonio: '',
    tipo: '',
    status: ''
  };

  ngOnInit() {
    const funcionario = JSON.parse(localStorage.getItem('funcionario') || '{}');
    this.perfilId = funcionario.perfil_id || 2;
    this.nivelAcesso = funcionario.nivel_acesso || 'operador';

    this.carregarDados();
  }

  carregarDados() {
    this.equipamentoService.listar(this.paginaAtual, this.itensPorPagina, this.filtros).subscribe({
      next: (resposta) => {
        this.equipamentos = resposta.paginacao.data;
        this.paginaAtual = resposta.paginacao.current_page;
        this.totalPaginas = resposta.paginacao.last_page;

        this.totalGeral = resposta.resumo.total;
        this.totalAtivos = resposta.resumo.ativos;
        this.totalManutencao = resposta.resumo.manutencao;
        this.totalTransferidos = resposta.resumo.transferidos || 0;
      }
    });
  }

  aplicarFiltros() {
    this.paginaAtual = 1;
    this.carregarDados();
  }

  limparFiltros() {
    this.filtros = { nome: '', numero_patrimonio: '', tipo: '', status: '' };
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

  abrirDetalhes(item: any) {
    this.equipamentoDetalhes = item;
    this.mostrarModalDetalhes = true;
  }

  fecharDetalhes() {
    this.mostrarModalDetalhes = false;
    this.equipamentoDetalhes = null;
  }

  salvar() {
    this.equipamentoAtual.organizacao_id = 1;
    const acao = this.equipamentoAtual.id
      ? this.equipamentoService.atualizar(this.equipamentoAtual.id, this.equipamentoAtual)
      : this.equipamentoService.criar(this.equipamentoAtual);

    acao.subscribe({
      next: () => {
        this.carregarDados();
        this.fecharModal();
      },
      error: (err) => alert('Erro ao salvar: ' + (err.error?.message || 'Verifique os dados'))
    });
  }

  excluir(id: number) {
    if (confirm('Tem a certeza que deseja excluir este equipamento?')) {
      this.equipamentoService.excluir(id).subscribe({
        next: () => this.carregarDados(),
        error: () => alert('Erro ao excluir.')
      });
    }
  }
}