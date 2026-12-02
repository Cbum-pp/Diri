(function () {
    'use strict';

    var formulario = document.querySelector('form[data-formulario-tramite]');
    if (!formulario) {
        return;
    }

    var lista = document.getElementById('lista-documentos');
    var buscador = document.getElementById('buscar-documento');
    var resumen = document.getElementById('resumen-documentos');
    var sinDocumentos = document.getElementById('sin-documentos');
    var avisoSimilares = document.getElementById('similares');
    var tramiteId = formulario.getAttribute('data-id') || '';
    var tocados = {};
    var temporizador = null;
    var meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    function campo(nombre) {
        return formulario.elements[nombre];
    }

    function hoy() {
        var maximo = campo('fecha_verificacion').getAttribute('max');
        return maximo || '';
    }

    function urlValida(valor) {
        try {
            var url = new URL(valor);
            return (url.protocol === 'http:' || url.protocol === 'https:') && valor.length <= 2048;
        } catch (error) {
            return false;
        }
    }

    var reglas = {
        nombre: function (valor) {
            var texto = valor.trim();
            if (texto === '') {
                return 'Escribe el nombre del trámite.';
            }
            if (texto.length < 5) {
                return 'El nombre debe tener al menos 5 caracteres.';
            }
            if (texto.length > 200) {
                return 'El nombre puede tener como máximo 200 caracteres.';
            }
            return '';
        },
        descripcion: function (valor) {
            var texto = valor.trim();
            if (texto === '') {
                return 'Escribe la descripción del trámite.';
            }
            if (texto.length < 20) {
                return 'La descripción es muy corta. Escribe al menos 20 caracteres (llevas ' + texto.length + ').';
            }
            if (texto.length > 5000) {
                return 'La descripción puede tener como máximo 5000 caracteres.';
            }
            return '';
        },
        fuente_url: function (valor) {
            var texto = valor.trim();
            if (texto !== '' && !urlValida(texto)) {
                return 'Escribe una dirección válida que empiece con http:// o https://, por ejemplo https://www.segip.gob.bo.';
            }
            return '';
        },
        fecha_verificacion: function (valor) {
            if (valor === '') {
                return '';
            }
            if (campo('fuente_url').value.trim() === '') {
                return 'Indica el enlace de la fuente para registrar la fecha de verificación.';
            }
            if (!/^\d{4}-\d{2}-\d{2}$/.test(valor) || isNaN(new Date(valor + 'T00:00:00').getTime())) {
                return 'Escribe una fecha válida.';
            }
            if (hoy() !== '' && valor > hoy()) {
                return 'La fecha de verificación no puede ser posterior a hoy.';
            }
            return '';
        }
    };

    function mostrarMensaje(elemento, contenedor, mensaje) {
        if (!contenedor) {
            return mensaje === '';
        }
        contenedor.textContent = mensaje;
        contenedor.hidden = mensaje === '';
        elemento.classList.toggle('campo-invalido', mensaje !== '');
        if (mensaje === '') {
            elemento.removeAttribute('aria-invalid');
        } else {
            elemento.setAttribute('aria-invalid', 'true');
        }
        return mensaje === '';
    }

    function validarCampo(nombre) {
        var elemento = campo(nombre);
        return mostrarMensaje(elemento, document.getElementById('error-' + nombre), reglas[nombre](elemento.value));
    }

    function validarVigencia(entrada) {
        var item = entrada.closest('.documento-item');
        var seleccion = item.querySelector('[data-seleccion]');
        var mensaje = '';
        var valor = entrada.value.trim();
        if (seleccion.checked && valor !== '') {
            var numero = Number(valor);
            if (!/^\d+$/.test(valor) || numero < 1 || numero > 65535) {
                mensaje = 'La vigencia debe ser un número entero de días entre 1 y 65535.';
            }
        }
        return mostrarMensaje(entrada, document.getElementById('error-' + entrada.id), mensaje);
    }

    function actualizarContador(nombre, maximo) {
        var contador = document.getElementById('contador-' + nombre);
        var longitud = campo(nombre).value.length;
        contador.textContent = longitud + '/' + maximo;
        contador.classList.toggle('contador-limite', longitud >= maximo * 0.95);
    }

    function formatoFecha(valor) {
        var partes = valor.split('-');
        return Number(partes[2]) + ' de ' + meses[Number(partes[1]) - 1] + ' de ' + partes[0];
    }

    function actualizarVistaPrevia() {
        var nombre = campo('nombre').value.trim();
        var descripcion = campo('descripcion').value.trim();
        var fuente = campo('fuente_url').value.trim();
        var fecha = campo('fecha_verificacion').value;
        var estado = campo('estado').value;

        document.getElementById('vista-nombre').textContent = nombre === '' ? 'Nombre del trámite' : nombre;
        document.getElementById('vista-descripcion').textContent = descripcion === ''
            ? 'La descripción aparecerá aquí.'
            : (descripcion.length > 155 ? descripcion.slice(0, 155).trimEnd() + '…' : descripcion);
        document.getElementById('vista-estado').textContent = estado === 'activo' ? 'ACTIVO' : 'INACTIVO (oculto al público)';

        var vistaFuente = document.getElementById('vista-fuente');
        vistaFuente.textContent = '';
        if (fuente !== '' && urlValida(fuente)) {
            var enlace = document.createElement('a');
            enlace.className = 'fuente';
            enlace.href = fuente;
            enlace.target = '_blank';
            enlace.rel = 'noopener noreferrer';
            enlace.textContent = 'Consultar fuente oficial ↗';
            vistaFuente.appendChild(enlace);
        } else {
            vistaFuente.textContent = 'Fuente pendiente de registrar.';
        }

        document.getElementById('vista-verificacion').textContent = /^\d{4}-\d{2}-\d{2}$/.test(fecha)
            ? 'Verificado el ' + formatoFecha(fecha) + '.'
            : 'Fecha de verificación pendiente.';

        var vistaDocumentos = document.getElementById('vista-documentos');
        vistaDocumentos.textContent = '';
        var marcados = lista.querySelectorAll('[data-seleccion]:checked');
        if (marcados.length === 0) {
            var vacio = document.createElement('li');
            vacio.textContent = 'Aún no hay documentos seleccionados.';
            vistaDocumentos.appendChild(vacio);
        }
        Array.prototype.forEach.call(marcados, function (marca) {
            var item = marca.closest('.documento-item');
            var obligatorio = item.querySelector('input[name$="[obligatorio]"]').checked;
            var li = document.createElement('li');
            li.textContent = item.getAttribute('data-nombre') + (obligatorio ? '' : ' (opcional)');
            vistaDocumentos.appendChild(li);
        });
    }

    function actualizarDocumentos() {
        var items = lista.querySelectorAll('.documento-item');
        var seleccionados = 0;
        Array.prototype.forEach.call(items, function (item) {
            var marca = item.querySelector('[data-seleccion]');
            var detalle = item.querySelector('[data-detalle]');
            detalle.hidden = !marca.checked;
            item.classList.toggle('documento-marcado', marca.checked);
            if (marca.checked) {
                seleccionados++;
            }
        });
        resumen.textContent = seleccionados + (seleccionados === 1 ? ' documento seleccionado.' : ' documentos seleccionados.');
    }

    function normalizar(texto) {
        return texto.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }

    function filtrarDocumentos() {
        var consulta = normalizar(buscador.value.trim());
        var visibles = 0;
        Array.prototype.forEach.call(lista.querySelectorAll('.documento-item'), function (item) {
            var coincide = consulta === '' || normalizar(item.getAttribute('data-nombre')).indexOf(consulta) !== -1;
            item.hidden = !coincide;
            if (coincide) {
                visibles++;
            }
        });
        sinDocumentos.hidden = visibles !== 0;
    }

    function buscarSimilares() {
        var texto = campo('nombre').value.trim();
        if (texto.length < 4) {
            avisoSimilares.hidden = true;
            return;
        }
        var direccion = 'index.php?pagina=tramites_similares&texto=' + encodeURIComponent(texto);
        if (tramiteId !== '') {
            direccion += '&excluir=' + encodeURIComponent(tramiteId);
        }
        fetch(direccion, { headers: { Accept: 'application/json' } })
            .then(function (respuesta) {
                return respuesta.ok ? respuesta.json() : [];
            })
            .then(function (similares) {
                if (campo('nombre').value.trim() !== texto) {
                    return;
                }
                avisoSimilares.textContent = '';
                if (similares.length === 0) {
                    avisoSimilares.hidden = true;
                    return;
                }
                var titulo = document.createElement('strong');
                titulo.textContent = 'Ya existen trámites parecidos. Revisa antes de crear uno duplicado:';
                avisoSimilares.appendChild(titulo);
                var ul = document.createElement('ul');
                similares.forEach(function (similar) {
                    var li = document.createElement('li');
                    var enlace = document.createElement('a');
                    enlace.href = 'index.php?pagina=editar_tramite&id=' + encodeURIComponent(similar.id);
                    enlace.target = '_blank';
                    enlace.rel = 'noopener';
                    enlace.textContent = similar.nombre;
                    li.appendChild(enlace);
                    li.appendChild(document.createTextNode(similar.estado === 'activo' ? ' (activo)' : ' (inactivo)'));
                    ul.appendChild(li);
                });
                avisoSimilares.appendChild(ul);
                avisoSimilares.hidden = false;
            })
            .catch(function () {
                avisoSimilares.hidden = true;
            });
    }

    function programarSimilares() {
        window.clearTimeout(temporizador);
        temporizador = window.setTimeout(buscarSimilares, 400);
    }

    ['nombre', 'descripcion', 'fuente_url', 'fecha_verificacion'].forEach(function (nombre) {
        var elemento = campo(nombre);
        elemento.addEventListener('blur', function () {
            tocados[nombre] = true;
            validarCampo(nombre);
            if (nombre === 'fuente_url' && tocados.fecha_verificacion) {
                validarCampo('fecha_verificacion');
            }
        });
        elemento.addEventListener('input', function () {
            if (tocados[nombre]) {
                validarCampo(nombre);
            }
            if (nombre === 'fuente_url' && tocados.fecha_verificacion) {
                validarCampo('fecha_verificacion');
            }
            if (nombre === 'nombre') {
                actualizarContador('nombre', 200);
                programarSimilares();
            }
            if (nombre === 'descripcion') {
                actualizarContador('descripcion', 5000);
            }
            actualizarVistaPrevia();
        });
    });

    campo('estado').addEventListener('change', actualizarVistaPrevia);
    campo('fecha_verificacion').addEventListener('change', function () {
        tocados.fecha_verificacion = true;
        validarCampo('fecha_verificacion');
        actualizarVistaPrevia();
    });

    lista.addEventListener('change', function (evento) {
        actualizarDocumentos();
        actualizarVistaPrevia();
        var item = evento.target.closest('.documento-item');
        if (item) {
            validarVigencia(item.querySelector('input[type="number"]'));
        }
    });

    lista.addEventListener('input', function (evento) {
        if (evento.target.type === 'number') {
            validarVigencia(evento.target);
        }
    });

    buscador.addEventListener('input', filtrarDocumentos);
    buscador.addEventListener('keydown', function (evento) {
        if (evento.key === 'Enter') {
            evento.preventDefault();
        }
    });

    document.getElementById('actualizar-documentos').addEventListener('click', function (boton) {
        var control = boton.currentTarget;
        control.disabled = true;
        control.textContent = 'Actualizando…';
        fetch(window.location.href, { headers: { Accept: 'text/html' } })
            .then(function (respuesta) {
                return respuesta.text();
            })
            .then(function (html) {
                var documento = new DOMParser().parseFromString(html, 'text/html');
                var nuevos = 0;
                Array.prototype.forEach.call(documento.querySelectorAll('#lista-documentos .documento-item'), function (item) {
                    if (!lista.querySelector('.documento-item[data-id="' + item.getAttribute('data-id') + '"]')) {
                        var marca = item.querySelector('[data-seleccion]');
                        marca.checked = false;
                        lista.appendChild(document.importNode(item, true));
                        nuevos++;
                    }
                });
                actualizarDocumentos();
                filtrarDocumentos();
                resumen.textContent = nuevos === 0
                    ? 'No hay documentos nuevos. ' + resumen.textContent
                    : nuevos + (nuevos === 1 ? ' documento nuevo agregado. ' : ' documentos nuevos agregados. ') + resumen.textContent;
            })
            .catch(function () {
                resumen.textContent = 'No se pudo actualizar la lista. Intenta de nuevo.';
            })
            .then(function () {
                control.disabled = false;
                control.textContent = 'Actualizar lista';
            });
    });

    formulario.addEventListener('submit', function (evento) {
        var primero = null;
        ['nombre', 'descripcion', 'fuente_url', 'fecha_verificacion'].forEach(function (nombre) {
            tocados[nombre] = true;
            if (!validarCampo(nombre) && primero === null) {
                primero = campo(nombre);
            }
        });
        Array.prototype.forEach.call(lista.querySelectorAll('.documento-item'), function (item) {
            var entrada = item.querySelector('input[type="number"]');
            if (!validarVigencia(entrada) && primero === null) {
                primero = entrada;
            }
        });
        if (primero !== null) {
            evento.preventDefault();
            primero.focus();
        }
    });

    actualizarContador('nombre', 200);
    actualizarContador('descripcion', 5000);
    actualizarDocumentos();
    actualizarVistaPrevia();
    if (campo('nombre').value.trim() !== '') {
        buscarSimilares();
    }
}());
