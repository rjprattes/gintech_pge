import { Component, inject } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router'; 
import { AuthService } from '../../services/auth.service';
import { AssinaturaInstitucionalComponent } from '../../components/assinatura-institucional/assinatura-institucional.component';

@Component({
  selector: 'app-login',
  standalone: true,
  imports: [ReactiveFormsModule, AssinaturaInstitucionalComponent],
  templateUrl: './login.component.html'
})
export class LoginComponent {
  private fb = inject(FormBuilder);
  private authService = inject(AuthService);
  private router = inject(Router);

  loginForm = this.fb.group({
    cpf: ['', Validators.required],
    senha: ['', Validators.required]
  });

  onSubmit() {
    if (this.loginForm.valid) {
      this.authService.login(this.loginForm.value).subscribe({
        next: (res) => {
          // 1. Guarda o token de acesso (para enviar nas próximas requisições da API)
          if (res.token) {
            localStorage.setItem('token', res.token);
          }
          
          // 2. Guarda os dados do funcionário (que agora incluirá o perfil_id numérico)
          if (res.funcionario) {
            localStorage.setItem('funcionario', JSON.stringify(res.funcionario));
          }
          
          // 3. Redireciona para o painel
          this.router.navigate(['/painel']); 
        },
        error: (err) => {
          alert(err.error.message || 'Erro ao realizar login.');
        }
      });
    }
  }
}