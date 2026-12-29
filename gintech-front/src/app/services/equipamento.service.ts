import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';

@Injectable({ providedIn: 'root' })
export class EquipamentoService {
  private http = inject(HttpClient);
  private apiUrl = 'http://10.182.104.21:8000/api';

  listar(pagina: number, limite: number, filtros: any = {}): Observable<any> {
    let params = new HttpParams()
      .set('page', pagina)
      .set('per_page', limite);

    if (filtros.busca) params = params.set('busca', filtros.busca);
    if (filtros.nome) params = params.set('nome', filtros.nome);
    if (filtros.numero_patrimonio) params = params.set('numero_patrimonio', filtros.numero_patrimonio);
    if (filtros.numero_serie) params = params.set('numero_serie', filtros.numero_serie);
    if (filtros.tipo) params = params.set('tipo', filtros.tipo);
    if (filtros.usuario) params = params.set('usuario', filtros.usuario);
    if (filtros.setor) params = params.set('setor', filtros.setor);
    if (filtros.status) params = params.set('status', filtros.status);
    if (filtros.aba) params = params.set('aba', filtros.aba);

    return this.http.get(`${this.apiUrl}/equipamentos`, { params });
  }

  obterDetalhes(id: number): Observable<any> {
    return this.http.get(`${this.apiUrl}/equipamentos/${id}`);
  }

  listarMonitoresDesktops(pagina: number = 1, limite: number = 15, filtros: any = {}): Observable<any> {
    let params = new HttpParams()
      .set('page', pagina)
      .set('per_page', limite);

    if (filtros.busca) params = params.set('busca', filtros.busca);
    if (filtros.setor) params = params.set('setor', filtros.setor);
    if (filtros.qtd_monitores) params = params.set('qtd_monitores', filtros.qtd_monitores);
    if (filtros.tipo_equipamento) params = params.set('tipo_equipamento', filtros.tipo_equipamento);
    if (filtros.origem_tela) params = params.set('origem_tela', filtros.origem_tela);

    return this.http.get(`${this.apiUrl}/equipamentos/monitores-desktops`, { params });
  }

  buscarRapido(termo: string): Observable<any> {
    return this.listar(1, 8, { busca: termo });
  }

  criar(dados: any) { return this.http.post(`${this.apiUrl}/equipamentos`, dados); }
  atualizar(id: number, dados: any) { return this.http.put(`${this.apiUrl}/equipamentos/${id}`, dados); }
  excluir(id: number) { return this.http.delete(`${this.apiUrl}/equipamentos/${id}`); }
  restaurar(id: number, motivo?: string): Observable<any> {
    return this.http.post(`${this.apiUrl}/equipamentos/${id}/restaurar`, motivo ? { motivo } : {});
  }
  listarLogs(pagina: number = 1, categoria: string = 'todos') {
    const params = new HttpParams()
      .set('page', pagina)
      .set('categoria', categoria);
    return this.http.get<any>(`${this.apiUrl}/logs-auditoria`, { params });
  }

  obterDashboard(): Observable<any> {
    return this.http.get(`${this.apiUrl}/dashboard`);
  }

  listarOpcoesMovimentacao(): Observable<any> {
    return this.http.get(`${this.apiUrl}/movimentacoes/opcoes`);
  }

  registrarMovimentacao(dados: any): Observable<any> {
    return this.http.post(`${this.apiUrl}/movimentacoes`, dados);
  }

  listarMovimentacoesEquipamento(id: number): Observable<any> {
    return this.http.get(`${this.apiUrl}/equipamentos/${id}/movimentacoes`);
  }

  definirUsuarioPrincipal(id: number, payload: { acesso_log_id?: number; usuario_login?: string; usuario_nome?: string; usuario_email?: string; usuario_cargo?: string; observacao?: string }): Observable<any> {
    return this.http.patch(`${this.apiUrl}/equipamentos/${id}/usuario-principal`, payload);
  }
}
