# Backend de MediCitas (PHP + MySQL)

API REST en PHP que usa el frontend con `fetch()` (ver `front/js/compartido/api.js`).

## Instalación (XAMPP)

1. Encender Apache y MySQL.
2. Copiar la carpeta `medicitas` dentro de `C:\xampp\htdocs\`.
3. En `http://localhost/phpmyadmin`, pestaña SQL, ejecutar `back/sql/medicitas.sql`.
4. Abrir `http://localhost/medicitas/front/paginas/login.html`.

## Usuarios de prueba

| Rol | Usuario | Contraseña |
|-----|---------|------------|
| Administrador | admin | admin123 |
| Recepción | recepcion | recep123 |
| Doctor | dr.mendez | doctor123 |
| Paciente | carlos@correo.com | paciente123 |

## Rutas

| Archivo | Métodos | Integrante |
|---------|---------|------------|
| api/sesion.php | POST, GET, DELETE | 1 |
| api/registro.php | POST | 1 |
| api/resumen.php | GET | 1 |
| api/citas.php | GET, POST, PUT, DELETE | 2 |
| api/horarios.php | GET | 2 |
| api/pacientes.php | GET, POST, PUT, DELETE | 3 |
| api/archivos.php | GET, POST, DELETE | 3 |
| api/usuarios.php | GET, POST, PUT | 3 |
| api/especialidades.php | GET, POST, PUT, DELETE | 4 |
| api/doctores.php | GET, POST, PUT, DELETE | 4 |
| api/disponibilidad.php | GET, PUT | 4 |
| api/comprobante.php | GET | 4 |