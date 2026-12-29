import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { AuthService } from '../../services/auth.service';

@Component({
  selector: 'app-perfil',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './perfil.component.html'
})
export class PerfilComponent implements OnInit {
  private authService = inject(AuthService);

  carregando = false;
  erroCarregamento = '';

  perfil: any = null;
  sessoesAtivas = 0;
  maquinas: any[] = [];

  // Formulário de alteração de senha
  senhaAtual = '';
  novaSenha = '';
  confirmarNovaSenha = '';
  revogarOutrasSessoes = true;
  salvandoSenha = false;
  erroSenha = '';
  sucessoSenha = '';

  // Modal de detalhes técnicos de uma máquina vinculada
  mostrarModalDetalhes = false;
  equipamentoDetalhes: any = null;
  abaPerifericoDetalhes: 'periferico' | 'rede' | 'integrado' | 'sistema' = 'periferico';
  buscaPerifericoDetalhes = '';
  buscaSoftwareDetalhes = '';

  ngOnInit() {
    this.carregarPerfil();
  }

  carregarPerfil() {
    this.carregando = true;
    this.erroCarregamento = '';

    this.authService.obterPerfil().subscribe({
      next: (res) => {
        this.perfil = res.perfil || null;
        this.sessoesAtivas = res.sessoes_ativas || 0;
        this.maquinas = res.maquinas || [];
        this.carregando = false;
      },
      error: (err) => {
        this.carregando = false;
        this.erroCarregamento = err.error?.message || 'Não foi possível carregar os dados do seu perfil.';
      }
    });
  }

  get iniciais(): string {
    const nome = (this.perfil?.nome || '').trim();
    const partes = nome.split(/\s+/).filter(Boolean);
    if (partes.length === 0) return 'US';
    if (partes.length === 1) return partes[0].slice(0, 2).toUpperCase();
    return (partes[0][0] + partes[partes.length - 1][0]).toUpperCase();
  }

  formatarCpf(cpf: string | null): string {
    if (!cpf) return '—';
    const digitos = cpf.replace(/\D/g, '');
    if (digitos.length !== 11) return cpf;
    return digitos.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
  }

  alterarSenha() {
    this.erroSenha = '';
    this.sucessoSenha = '';

    if (!this.senhaAtual) {
      this.erroSenha = 'Informe sua senha atual.';
      return;
    }
    if (!this.novaSenha || this.novaSenha.length < 6) {
      this.erroSenha = 'A nova senha deve ter no mínimo 6 caracteres.';
      return;
    }
    if (this.novaSenha !== this.confirmarNovaSenha) {
      this.erroSenha = 'A confirmação da nova senha não coincide.';
      return;
    }
    if (this.novaSenha === this.senhaAtual) {
      this.erroSenha = 'A nova senha deve ser diferente da senha atual.';
      return;
    }

    this.salvandoSenha = true;
    this.authService.alterarMinhaSenha({
      senha_atual: this.senhaAtual,
      nova_senha: this.novaSenha,
      nova_senha_confirmation: this.confirmarNovaSenha,
      revogar_outras_sessoes: this.revogarOutrasSessoes
    }).subscribe({
      next: (res) => {
        this.salvandoSenha = false;
        this.sucessoSenha = res.message || 'Senha alterada com sucesso!';
        if (typeof res.sessoes_ativas === 'number') {
          this.sessoesAtivas = res.sessoes_ativas;
        }
        this.senhaAtual = '';
        this.novaSenha = '';
        this.confirmarNovaSenha = '';
      },
      error: (err) => {
        this.salvandoSenha = false;
        const errosValidacao = err.error?.errors
          ? Object.values(err.error.errors).flat().join(' ')
          : null;
        this.erroSenha = errosValidacao || err.error?.message || 'Erro ao alterar a senha.';
      }
    });
  }

  abrirDetalhes(item: any) {
    this.equipamentoDetalhes = item;
    this.abaPerifericoDetalhes = 'periferico';
    this.buscaPerifericoDetalhes = '';
    this.buscaSoftwareDetalhes = '';
    this.mostrarModalDetalhes = true;
  }

  fecharDetalhes() {
    this.mostrarModalDetalhes = false;
    this.equipamentoDetalhes = null;
    this.abaPerifericoDetalhes = 'periferico';
    this.buscaPerifericoDetalhes = '';
    this.buscaSoftwareDetalhes = '';
  }

  get ehAdminOuMaster(): boolean {
    return this.perfil?.nivel_acesso === 'admin' || this.perfil?.nivel_acesso === 'superadmin';
  }

  get contagemPerifericosPorGrupo(): { periferico: number; rede: number; integrado: number; sistema: number } {
    const lista = this.equipamentoDetalhes?.especificacao?.perifericos_conectados || [];
    const cont = { periferico: 0, rede: 0, integrado: 0, sistema: 0 };
    for (const p of lista) {
      const g = (p.grupo || 'periferico') as keyof typeof cont;
      if (g in cont) {
        cont[g]++;
      } else {
        cont.periferico++;
      }
    }
    return cont;
  }

  get perifericosDetalhesFiltrados(): any[] {
    const lista = this.equipamentoDetalhes?.especificacao?.perifericos_conectados || [];
    const termo = this.buscaPerifericoDetalhes.trim().toLowerCase();
    return lista.filter((p: any) => {
      const grupo = p.grupo || 'periferico';
      if (grupo !== this.abaPerifericoDetalhes) return false;
      if (!termo) return true;
      return `${p.categoria_amigavel || ''} ${p.categoria || ''} ${p.nome || ''} ${p.status || ''}`
        .toLowerCase()
        .includes(termo);
    });
  }

  classeBadgePeriferico(per: any): string {
    const grupo = per?.grupo || 'periferico';
    const cat = (per?.categoria_amigavel || '').toLowerCase();
    if (grupo === 'rede') {
      return 'bg-amber-50 border-amber-200 text-amber-800';
    }
    if (grupo === 'integrado') {
      return 'bg-slate-100 border-slate-200 text-slate-700';
    }
    if (grupo === 'sistema') {
      return 'bg-gray-100 border-gray-200 text-gray-500';
    }
    if (cat.includes('bluetooth')) {
      return 'bg-sky-50 border-sky-200 text-sky-800';
    }
    if (cat.includes('token') || cat.includes('biom')) {
      return 'bg-indigo-50 border-indigo-200 text-indigo-800';
    }
    return 'bg-emerald-50 border-emerald-200 text-emerald-800';
  }

  get softwaresDetalhesFiltrados(): any[] {
    const lista = this.equipamentoDetalhes?.especificacao?.softwares_instalados || [];
    const termo = this.buscaSoftwareDetalhes.trim().toLowerCase();
    if (!termo) return lista;
    return lista.filter((s: any) =>
      `${s.nome || ''} ${s.versao || ''} ${s.fabricante || ''}`.toLowerCase().includes(termo)
    );
  }

  itensDetalhesAlmoxarifado(detalhes: Record<string, any> | null | undefined): { rotulo: string; valor: string }[] {
    if (!detalhes || typeof detalhes !== 'object') return [];
    const mapaRotulos: Record<string, string> = {
      marca_modelo: 'Marca / Modelo',
      polegadas: 'Tamanho (Polegadas)',
      resolucao: 'Resolução',
      entradas: 'Entradas / Conexões',
      conexao: 'Tipo de Conexão',
      ip_rede: 'IP / Endereço de Rede',
      conectividade: 'Conectividade',
      observacoes: 'Observações'
    };

    return Object.entries(detalhes)
      .filter(([, valor]) => valor !== null && valor !== undefined && String(valor).trim() !== '')
      .map(([chave, valor]) => ({
        rotulo: mapaRotulos[chave] || chave,
        valor: String(valor)
      }));
  }

  temEspecificacoesHardware(esp: any): boolean {
    if (!esp) return false;
    return !!(
      esp.processador ||
      esp.ram_total ||
      esp.bios ||
      esp.slots_memoria ||
      esp.placas_video ||
      esp.discos_fisicos ||
      esp.particoes_logicas
    );
  }

  resumoItem(eq: any): string {
    if (eq.especificacao?.ram_total || eq.especificacao?.processador) {
      return `${eq.especificacao?.ram_total || '—'} RAM • ${eq.monitores?.length || 0} monitor(es)`;
    }
    const detalhes = this.itensDetalhesAlmoxarifado(eq.detalhes_almoxarifado);
    if (detalhes.length > 0) {
      return detalhes.slice(0, 2).map(d => `${d.rotulo}: ${d.valor}`).join(' • ');
    }
    return eq.quantidade > 1 ? `${eq.quantidade} unidades vinculadas` : 'Item de almoxarifado';
  }
}
