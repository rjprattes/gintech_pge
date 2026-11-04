import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';

export const adminGuard: CanActivateFn = (route, state) => {
  const router = inject(Router);
  const funcionario = JSON.parse(localStorage.getItem('funcionario') || '{}');

  if (funcionario?.nivel_acesso === 'admin') {
    return true;
  }

  alert('Acesso restrito a administradores.');
  router.navigate(['/dashboard']);
  return false;
};