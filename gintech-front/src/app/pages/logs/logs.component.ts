import { Component, OnInit } from '@angular/core';
import { EquipamentoService } from '../../services/equipamento.service';
import { CommonModule } from '@angular/common';

@Component({
  selector: 'app-logs',
  templateUrl: './logs.component.html',
  standalone: true,
  imports: [CommonModule],
})
export class LogsComponent implements OnInit {
  logs: any[] = [];
  paginaAtual = 1;
  totalPaginas = 1;
  carregando = false;
  restaurandoId: number | null = null;
  mensagemSucesso = '';
  mensagemErro = '';

  constructor(private equipamentoService: EquipamentoService) {}

  ngOnInit() {
    this.carregarLogs();
  }

  carregarLogs() {
    this.carregando = true;
    this.equipamentoService.listarLogs(this.paginaAtual).subscribe({
      next: (resposta) => {
        this.logs = resposta.data || [];
        this.paginaAtual = resposta.current_page || 1;
        this.totalPaginas = resposta.last_page || 1;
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