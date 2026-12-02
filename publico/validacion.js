(function () {
    'use strict';

    var formulario = document.querySelector('form[data-validar]');
    if (!formulario) {
        return;
    }

    var patronNombre = /^[\p{L}\p{M}]+(?:[ '’-][\p{L}\p{M}]+)*$/u;
    var tocados = {};

    function contarLetras(texto) {
        var coincidencias = texto.match(/\p{L}/gu);
        return coincidencias ? coincidencias.length : 0;
    }

    function validarNombre(etiqueta, opcional) {
        return function (valor) {
            var texto = valor.trim();
            if (texto === '') {
                return opcional ? '' : 'Escribe ' + etiqueta + '.';
            }
            if (/\d/.test(texto)) {
                return 'No se permiten números en ' + etiqueta + '.';
            }
            if (!patronNombre.test(texto)) {
                return 'No se permiten caracteres especiales en ' + etiqueta + '. Solo letras, espacios, guion o apóstrofo.';
            }
            if (contarLetras(texto) < 3) {
                return 'Debe tener al menos 3 letras.';
            }
            if (texto.length > 50) {
                return 'Puede tener como máximo 50 caracteres.';
            }
            return '';
        };
    }

    var reglas = {
        nombre: validarNombre('el nombre', false),
        apellido_paterno: validarNombre('el apellido paterno', false),
        apellido_materno: validarNombre('el apellido materno', true),
        correo: function (valor) {
            var texto = valor.trim();
            if (texto === '') {
                return 'Escribe tu correo electrónico.';
            }
            if (texto.length > 254 || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(texto)) {
                return 'Escribe un correo válido, por ejemplo nombre@correo.com.';
            }
            return '';
        },
        contrasena: function (valor) {
            if (valor === '') {
                return 'Escribe una contraseña.';
            }
            if (valor.length < 8) {
                return 'La contraseña debe tener al menos 8 caracteres.';
            }
            if (valor.length > 72) {
                return 'La contraseña puede tener como máximo 72 caracteres.';
            }
            if (!/\p{L}/u.test(valor)) {
                return 'La contraseña debe incluir al menos una letra.';
            }
            if (!/\p{N}/u.test(valor)) {
                return 'La contraseña debe incluir al menos un número.';
            }
            return '';
        },
        confirmacion: function (valor) {
            if (valor === '') {
                return 'Repite la contraseña.';
            }
            if (valor !== formulario.elements.contrasena.value) {
                return 'Las contraseñas no coinciden.';
            }
            return '';
        }
    };

    function mostrar(campo) {
        var regla = reglas[campo.name];
        var contenedor = document.getElementById('error-' + campo.name);
        if (!regla || !contenedor) {
            return true;
        }
        var mensaje = regla(campo.value);
        contenedor.textContent = mensaje;
        contenedor.hidden = mensaje === '';
        campo.classList.toggle('campo-invalido', mensaje !== '');
        if (mensaje === '') {
            campo.removeAttribute('aria-invalid');
        } else {
            campo.setAttribute('aria-invalid', 'true');
        }
        return mensaje === '';
    }

    Object.keys(reglas).forEach(function (nombre) {
        var campo = formulario.elements[nombre];
        if (!campo) {
            return;
        }
        campo.addEventListener('blur', function () {
            tocados[nombre] = true;
            mostrar(campo);
            if (nombre === 'contrasena' && tocados.confirmacion) {
                mostrar(formulario.elements.confirmacion);
            }
        });
        campo.addEventListener('input', function () {
            if (tocados[nombre]) {
                mostrar(campo);
            }
            if (nombre === 'contrasena' && tocados.confirmacion) {
                mostrar(formulario.elements.confirmacion);
            }
        });
    });

    formulario.addEventListener('submit', function (evento) {
        var primero = null;
        Object.keys(reglas).forEach(function (nombre) {
            var campo = formulario.elements[nombre];
            if (!campo) {
                return;
            }
            tocados[nombre] = true;
            if (!mostrar(campo) && !primero) {
                primero = campo;
            }
        });
        if (primero) {
            evento.preventDefault();
            primero.focus();
        }
    });
}());
