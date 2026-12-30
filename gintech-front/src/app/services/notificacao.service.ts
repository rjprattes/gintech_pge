import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, Subject } from 'rxjs';

export interface NotificacaoPreferencias {
  ativo: boolean;
  notificar_novo_acesso: boolean;
  notificar_troca_monitor: boolean;
  notificar_novo_chamado: boolean;
  expirar_apos_horas: number | null;
  toast_ativo: boolean;
  toast_duracao_segundos: number;
  marcado_tudo_lido_em?: string | null;
}

export interface NotificacaoItem {
  chave: string;
  origem: 'acesso' | 'monitor' | 'chamado';
  referencia_id: number;
  equipamento_id: number | null;
  maquina: string;
  setor?: string | null;
  tipo_evento: string;
  titulo: string;
  descricao: string;
  aba_destino: 'acessos' | 'monitores' | 'chamados';
  ocorrido_em?: string | null;
  detectado_em?: string | null;
  lida: boolean;
}

@Injectable({ providedIn: 'root' })
export class NotificacaoService {
  private http = inject(HttpClient);
  private apiUrl = 'http://10.182.104.21:8000/api/notificacoes';
  private atualizacaoSubject = new Subject<void>();
  readonly aoSolicitarAtualizacao$ = this.atualizacaoSubject.asObservable();

  solicitarAtualizacao() {
    this.atualizacaoSubject.next();
  }

  listar(): Observable<{
    total_nao_lidas: number;
    notificacoes: NotificacaoItem[];
    preferencias: NotificacaoPreferencias;
  }> {
    return this.http.get<any>(this.apiUrl);
  }

  atualizarPreferencias(payload: Partial<NotificacaoPreferencias>): Observable<any> {
    return this.http.patch(`${this.apiUrl}/preferencias`, payload);
  }

  marcarLida(origem: 'acesso' | 'monitor' | 'chamado', referencia_id: number, dispensar: boolean = false): Observable<any> {
    return this.http.post(`${this.apiUrl}/marcar-lida`, { origem, referencia_id, dispensar });
  }

  marcarTodasLidas(): Observable<any> {
    return this.http.post(`${this.apiUrl}/marcar-todas-lidas`, {});
  }
}
