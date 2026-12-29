import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';

export interface SolicitanteChamadoOpcao {
  nome: string;
  email: string | null;
  cargo: string | null;
  setor: string | null;
  equipamentos: {
    id: number;
    hostname: string | null;
    nome: string;
    tipo: string | null;
    numero_patrimonio: string | null;
  }[];
}

export interface ItemSolicitadoChamado {
  item: string;
  quantidade: number;
  detalhe?: string | null;
}

@Injectable({ providedIn: 'root' })
export class ChamadoService {
  private http = inject(HttpClient);
  private apiUrl = 'http://10.182.104.21:8000/api/chamados';

  obterOpcoes(): Observable<{
    solicitantes: SolicitanteChamadoOpcao[];
    setores: string[];
    itens_catalogo: string[];
    tipos_solicitacao: string[];
  }> {
    return this.http.get<any>(`${this.apiUrl}/opcoes`);
  }

  listar(pagina: number = 1, limite: number = 15, filtros: any = {}): Observable<any> {
    let params = new HttpParams()
      .set('page', pagina)
      .set('per_page', limite);

    if (filtros.busca) params = params.set('busca', filtros.busca);
    if (filtros.status) params = params.set('status', filtros.status);
    if (filtros.setor) params = params.set('setor', filtros.setor);
    if (filtros.tipo_solicitacao) params = params.set('tipo_solicitacao', filtros.tipo_solicitacao);
    if (filtros.prioridade) params = params.set('prioridade', filtros.prioridade);

    return this.http.get<any>(this.apiUrl, { params });
  }

  criar(payload: any): Observable<any> {
    return this.http.post<any>(this.apiUrl, payload);
  }

  atualizarStatus(id: number, status: string, observacao_resolucao?: string | null): Observable<any> {
    return this.http.patch<any>(`${this.apiUrl}/${id}/status`, {
      status,
      observacao_resolucao: observacao_resolucao || null
    });
  }
}
