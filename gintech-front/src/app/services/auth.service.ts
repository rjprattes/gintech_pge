import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { tap } from 'rxjs';

@Injectable({
  providedIn: 'root'
})
export class AuthService {
  private http = inject(HttpClient);
  private apiUrl = 'http://10.182.104.21:8000/api';

  login(credenciais: any) {
    return this.http.post<any>(`${this.apiUrl}/login`, credenciais).pipe(
      tap(response => {
        if (response.token) {
          localStorage.setItem('token', response.token);
          // Adicione esta linha para guardar os dados do funcionário em formato texto
          localStorage.setItem('funcionario', JSON.stringify(response.funcionario)); 
        }
      })
    );
  }

  obterPerfil() {
    return this.http.get<any>(`${this.apiUrl}/perfil`);
  }

  alterarMinhaSenha(dados: {
    senha_atual: string;
    nova_senha: string;
    nova_senha_confirmation: string;
    revogar_outras_sessoes: boolean;
  }) {
    return this.http.patch<any>(`${this.apiUrl}/perfil/senha`, dados);
  }
}