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

    if (filtros.nome) params = params.set('nome', filtros.nome);
    if (filtros.numero_patrimonio) params = params.set('numero_patrimonio', filtros.numero_patrimonio);
    if (filtros.numero_serie) params = params.set('numero_serie', filtros.numero_serie);
    if (filtros.tipo) params = params.set('tipo', filtros.tipo);
    if (filtros.setor) params = params.set('setor', filtros.setor);
    if (filtros.status) params = params.set('status', filtros.status);

    return this.http.get(`${this.apiUrl}/equipamentos`, { params });
}
  criar(dados: any) { return this.http.post(`${this.apiUrl}/equipamentos`, dados); }
  atualizar(id: number, dados: any) { return this.http.put(`${this.apiUrl}/equipamentos/${id}`, dados); }
  excluir(id: number) { return this.http.delete(`${this.apiUrl}/equipamentos/${id}`); }
  listarLogs(pagina: number = 1) { return this.http.get<any>(`${this.apiUrl}/logs-auditoria?page=${pagina}`); }
}