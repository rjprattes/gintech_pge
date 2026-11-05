import { Component, inject } from '@angular/core';
import { Router, RouterModule } from '@angular/router'; 
import { CommonModule } from '@angular/common';

@Component({
  selector: 'app-layout',
  standalone: true,
  imports: [RouterModule, CommonModule],
  templateUrl: './layout.component.html'
})
export class LayoutComponent {
  private router = inject(Router);
  menuAberto = true;

  alternarMenu() {
    this.menuAberto = !this.menuAberto;
  }

  sair() {
    localStorage.removeItem('token');
    localStorage.removeItem('funcionario');
    this.router.navigate(['/login']);
  }
}