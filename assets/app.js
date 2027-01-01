'use strict';
const root=document.documentElement;
try{if(localStorage.getItem('eems-theme')==='dark')root.dataset.theme='dark';}catch{}
document.getElementById('theme-toggle')?.addEventListener('click',()=>{
  const next=root.dataset.theme==='dark'?'light':'dark';root.dataset.theme=next;
  try{localStorage.setItem('eems-theme',next);}catch{}
});
document.getElementById('menu-toggle')?.addEventListener('click',()=>document.querySelector('.sidebar')?.classList.toggle('open'));
