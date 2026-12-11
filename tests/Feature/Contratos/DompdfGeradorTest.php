<?php

namespace Tests\Feature\Contratos;

use App\Support\Contratos\DompdfGerador;
use App\Support\Contratos\GeradorPdf;
use Tests\TestCase;

/**
 * PDF de verdade com o dompdf (P11). Os outros testes trocam o gerador por um
 * falso; este garante que a biblioteca está instalada e ligada.
 */
class DompdfGeradorTest extends TestCase
{
    public function test_dompdf_instalado_e_ligado_ao_gerador(): void
    {
        $this->assertInstanceOf(DompdfGerador::class, app(GeradorPdf::class));
    }

    public function test_gera_pdf_valido_com_acentos_e_varias_paginas(): void
    {
        $linhas = str_repeat('<tr><td>Remuneração mensal</td><td>R$ 1.234,56</td></tr>', 120);
        $html = <<<HTML
            <html><head><meta charset="utf-8"></head><body>
            <h1>Contrato de prestação de serviços nº 2026/0001</h1>
            <p>Cláusula 1ª — São Paulo, Goiânia, ação, coração, ç ã õ é ê í ó ú.</p>
            <table>{$linhas}</table>
            </body></html>
            HTML;

        $pdf = app(GeradorPdf::class)->gerar($html);

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', substr($pdf, -32));
        $this->assertGreaterThan(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf), 'a tabela longa quebra em mais de uma página');
    }

    public function test_imagem_externa_e_ignorada_sem_erro(): void
    {
        // isRemoteEnabled = false: o dompdf não baixa a imagem e segue com o resto do documento.
        $pdf = app(GeradorPdf::class)->gerar('<html><body><p>Logo</p><img src="https://exemplo.invalid/logo.png"></body></html>');

        $this->assertStringStartsWith('%PDF-', $pdf);
    }
}
