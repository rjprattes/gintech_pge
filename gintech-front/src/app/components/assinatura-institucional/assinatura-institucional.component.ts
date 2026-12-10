import { Component, Input } from '@angular/core';
import { CommonModule } from '@angular/common';

@Component({
  selector: 'app-assinatura-institucional',
  standalone: true,
  imports: [CommonModule],
  templateUrl: './assinatura-institucional.component.html'
})
export class AssinaturaInstitucionalComponent {
  @Input() orientacao: 'horizontal' | 'vertical' = 'horizontal';
  @Input() tema: 'claro' | 'escuro' = 'claro';
  @Input() tamanho: 'sm' | 'md' | 'lg' = 'md';
  @Input() mostrarOrgao = true;

  get brasaoSrc(): string {
    return this.tema === 'escuro'
      ? 'assets/brasao-es-branco.svg'
      : 'assets/brasao-es-colorido.svg';
  }
}
