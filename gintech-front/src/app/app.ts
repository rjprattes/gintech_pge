import { Component, OnInit } from '@angular/core';
import { RouterOutlet } from '@angular/router';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [RouterOutlet],
  templateUrl: './app.component.html'
})
export class App implements OnInit {
  title = 'gintech-front';

  ngOnInit() {
    const temaSalvo = localStorage.getItem('gintech_tema') || 'pge';
    document.documentElement.setAttribute('data-tema', temaSalvo);
  }
}
