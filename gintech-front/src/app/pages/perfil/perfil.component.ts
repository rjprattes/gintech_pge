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
    this.mostrarModalDetalhes = true;
  }

  fecharDetalhes() {
    this.mostrarModalDetalhes = false;
    this.equipamentoDetalhes = null;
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
