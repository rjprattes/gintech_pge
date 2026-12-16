import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';

@Injectable({ providedIn: 'root' })
export class AdminService {
  private http = inject(HttpClient);
  private apiUrl = 'http://10.182.104.21:8000/api/admin';

  listarUsuarios(filtros: any = {}): Observable<any> {
    let params = new HttpParams();
    if (filtros.busca) params = params.set('busca', filtros.busca);
    if (filtros.nivel_acesso) params = params.set('nivel_acesso', filtros.nivel_acesso);
    if (filtros.situacao) params = params.set('situacao', filtros.situacao);

    return this.http.get(`${this.apiUrl}/usuarios`, { params });
  }

  criarUsuario(dados: any): Observable<any> {
    return this.http.post(`${this.apiUrl}/usuarios`, dados);
  }

  atualizarUsuario(id: number, dados: any): Observable<any> {
    return this.http.put(`${this.apiUrl}/usuarios/${id}`, dados);
  }

  redefinirSenha(id: number, senha: string, revogarSessoes: boolean = true): Observable<any> {
    return this.http.patch(`${this.apiUrl}/usuarios/${id}/senha`, {
      senha,
      revogar_sessoes: revogarSessoes
    });
  }

  revogarSessoes(id: number): Observable<any> {
    return this.http.post(`${this.apiUrl}/usuarios/${id}/revogar-sessoes`, {});
  }

  listarAtividadesUsuario(id: number): Observable<any> {
    return this.http.get(`${this.apiUrl}/usuarios/${id}/atividades`);
  }

  listarAtividades(pagina: number = 1, filtros: any = {}): Observable<any> {
    let params = new HttpParams().set('page', pagina).set('per_page', 20);
    if (filtros.usuario_id) params = params.set('usuario_id', filtros.usuario_id);
    if (filtros.solicitante) params = params.set('solicitante', filtros.solicitante);
    if (filtros.tipo_id) params = params.set('tipo_id', filtros.tipo_id);
    if (filtros.equipamento) params = params.set('equipamento', filtros.equipamento);
    if (filtros.data_inicio) params = params.set('data_inicio', filtros.data_inicio);
    if (filtros.data_fim) params = params.set('data_fim', filtros.data_fim);

    return this.http.get(`${this.apiUrl}/atividades`, { params });
  }

  listarUptime(pagina: number = 1, filtros: any = {}): Observable<any> {
    let params = new HttpParams().set('page', pagina).set('per_page', 20);
    if (filtros.busca) params = params.set('busca', filtros.busca);
    if (filtros.setor) params = params.set('setor', filtros.setor);
    if (filtros.classificacao) params = params.set('classificacao', filtros.classificacao);
    if (filtros.ordem) params = params.set('ordem', filtros.ordem);

    return this.http.get(`${this.apiUrl}/uptime`, { params });
  }

  verificarAtividadeMaquina(id: number): Observable<any> {
    return this.http.post(`${this.apiUrl}/uptime/${id}/verificar-atividade`, {});
  }
}
