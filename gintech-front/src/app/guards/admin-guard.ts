import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';

export const adminGuard: CanActivateFn = (route, state) => {
  const router = inject(Router);
  const funcionario = JSON.parse(localStorage.getItem('funcionario') || '{}');

  if (funcionario?.nivel_acesso === 'admin' || funcionario?.nivel_acesso === 'superadmin') {
    return true;
  }

  alert('Acesso restrito a administradores.');
  router.navigate(['/painel']);
  return false;
};