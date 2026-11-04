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

  constructor(private equipamentoService: EquipamentoService) {}

  ngOnInit() {
    this.carregarLogs();
  }

  carregarLogs() {
    this.equipamentoService.listarLogs(this.paginaAtual).subscribe({
      next: (resposta) => {
        this.logs = resposta.data; // O Laravel manda os itens dentro de "data"
        this.paginaAtual = resposta.current_page;
        this.totalPaginas = resposta.last_page;
      },
      error: (err) => console.error('Erro ao buscar logs', err)
    });
  }
}