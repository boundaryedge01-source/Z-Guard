import 'package:material_ui/material_ui.dart';

/// Kode QR dari server sebagai baris "1"/"0", digambar tanpa pustaka gambar tambahan.
class QrMatrix extends StatelessWidget {
  const QrMatrix({super.key, required this.rows, this.size = 200, this.semanticLabel});

  final List<String> rows;
  final double size;
  final String? semanticLabel;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: semanticLabel,
      image: true,
      child: Container(
        color: Colors.white,
        // Zona tenang 4 modul di sekeliling kode, supaya mudah dipindai.
        padding: EdgeInsets.all(rows.isEmpty ? 0 : size / rows.length * 4),
        child: SizedBox.square(dimension: size, child: CustomPaint(painter: _QrPainter(rows))),
      ),
    );
  }
}

class _QrPainter extends CustomPainter {
  _QrPainter(this.rows);

  final List<String> rows;

  @override
  void paint(Canvas canvas, Size size) {
    if (rows.isEmpty) {
      return;
    }
    final cell = size.width / rows.length;
    final paint = Paint()..color = Colors.black;
    for (var y = 0; y < rows.length; y++) {
      final row = rows[y];
      for (var x = 0; x < row.length; x++) {
        if (row.codeUnitAt(x) == 0x31) {
          canvas.drawRect(Rect.fromLTWH(x * cell, y * cell, cell + 0.5, cell + 0.5), paint);
        }
      }
    }
  }

  @override
  bool shouldRepaint(_QrPainter oldDelegate) => oldDelegate.rows != rows;
}
